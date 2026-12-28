<?php

declare(strict_types=1);

namespace PHPWorkerGuard\LaravelOctane\Tests\Feature;

use Illuminate\Log\LogManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPWorkerGuard\Configuration\WorkerGuardConfig;
use PHPWorkerGuard\Events\RequestCompleted;
use PHPWorkerGuard\Exceptions\WorkerGuardException;
use PHPWorkerGuard\LaravelOctane\Tests\Fixtures\RecordingResetter;
use PHPWorkerGuard\LaravelOctane\WorkerGuardServiceProvider;
use stdClass;

final class ConfigurationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        RecordingResetter::$calls = [];
        RecordingResetter::$fails = false;
    }

    public function testDefaultsMatchTheCore(): void
    {
        self::assertEquals(new WorkerGuardConfig(), $this->guard()->context()->config);
        self::assertSame([], $this->guard()->resetters()->names());
    }

    public function testConfigurationFileCanBePublished(): void
    {
        $paths = ServiceProvider::pathsToPublish(WorkerGuardServiceProvider::class, 'worker-guard-config');

        self::assertSame([$this->application()->configPath('worker-guard.php')], array_values($paths));
        self::assertFileExists((string) array_key_first($paths));
    }

    public function testRegistersConfiguredResettersByPriority(): void
    {
        config()->set('worker-guard.resetters.register', [
            'low' => RecordingResetter::class,
            'high' => ['class' => RecordingResetter::class, 'priority' => 10],
        ]);

        self::assertSame(['high', 'low'], $this->guard()->resetters()->names());
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('invalidOptions')]
    public function testRejectsInvalidOptions(array $options, string $message): void
    {
        foreach ($options as $key => $value) {
            config()->set('worker-guard.' . $key, $value);
        }

        $this->expectException(WorkerGuardException::class);
        $this->expectExceptionMessage($message);

        $this->guard();
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidOptions(): iterable
    {
        yield 'core option' => [['monitoring.sample_size' => 2], 'must be at least 8, got 2'];
        yield 'unknown option' => [['typo' => 1], 'Unknown configuration option "typo"'];
        yield 'unknown logging option' => [['logging.level' => 'info'], 'Unknown configuration option "logging.level"'];
        yield 'logging switch' => [['logging.enabled' => 'yes'], '"logging.enabled" must be of type bool, string given'];
        yield 'logging channel' => [['logging.channel' => 5], '"logging.channel" must be of type string, int given'];
        yield 'missing class' => [
            ['resetters.register' => ['cart' => 'App\\Missing']],
            'Resetter "cart" must be a class that implements',
        ];
        yield 'not a resetter' => [['resetters.register' => ['cart' => stdClass::class]], 'got "stdClass"'];
        yield 'no class' => [['resetters.register' => ['cart' => ['priority' => 1]]], 'got "null"'];
        yield 'wrong priority' => [
            ['resetters.register' => ['cart' => ['class' => RecordingResetter::class, 'priority' => 'high']]],
            '"resetters.register.cart.priority" must be of type int, string given',
        ];
        yield 'unknown resetter option' => [
            ['resetters.register' => ['cart' => ['class' => RecordingResetter::class, 'order' => 1]]],
            'Unknown configuration option "resetters.register.cart.order"',
        ];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('logging')]
    public function testLogsProblemsAndHealthyRequestsOnlyWhenAsked(
        bool $enabled,
        bool $healthyRequests,
        bool $failing,
        array $expected,
    ): void {
        $handler = new TestHandler();
        config()->set('logging.channels.guard', [
            'driver' => 'custom',
            'via' => static fn (): Logger => new Logger('guard', [$handler]),
        ]);
        config()->set('worker-guard.logging', [
            'enabled' => $enabled,
            'channel' => 'guard',
            'healthy_requests' => $healthyRequests,
        ]);
        config()->set('worker-guard.resetters.register', ['a' => RecordingResetter::class]);
        RecordingResetter::$fails = $failing;

        $this->guard()->lifecycle()->beginRequest();
        // Octane leaves the log manager with an emptied application after each request.
        $sandbox = clone $this->application();
        $sandbox->flush();
        $this->application()->make(LogManager::class)->setApplication($sandbox);
        $report = $this->guard()->lifecycle()->endRequest();

        self::assertSame([], $report->guardFailures);
        self::assertSame($expected, array_map(
            static fn ($record): string => $record->level->getName(),
            $handler->getRecords(),
        ));
    }

    /**
     * @return iterable<string, array{bool, bool, bool, list<string>}>
     */
    public static function logging(): iterable
    {
        yield 'healthy request' => [true, false, false, []];
        yield 'healthy request, asked for' => [true, true, false, ['DEBUG']];
        yield 'failed resetter' => [true, false, true, ['ERROR']];
        yield 'logging off' => [false, true, true, []];
    }

    public function testGuardEventsReachLaravelListeners(): void
    {
        $numbers = [];
        Event::listen(static function (RequestCompleted $event) use (&$numbers): void {
            $numbers[] = $event->report->requestNumber;
        });

        $this->guard()->lifecycle()->beginRequest();
        $this->guard()->lifecycle()->endRequest();

        self::assertSame([1], $numbers);
    }
}
