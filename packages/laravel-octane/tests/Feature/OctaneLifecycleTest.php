<?php

declare(strict_types=1);

namespace PHPWorkerGuard\LaravelOctane\Tests\Feature;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Event;
use Laravel\Octane\Events\OperationReleased;
use Laravel\Octane\Events\RequestHandled;
use Laravel\Octane\Events\RequestReceived;
use Laravel\Octane\Events\RequestTerminated;
use Laravel\Octane\Events\WorkerErrorOccurred;
use Laravel\Octane\Events\WorkerStarting;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPWorkerGuard\DTO\LifecycleState;
use PHPWorkerGuard\DTO\RequestMemoryReport;
use PHPWorkerGuard\Events\RequestCompleted;
use PHPWorkerGuard\LaravelOctane\Tests\Fixtures\RecordingResetter;
use PHPWorkerGuard\WorkerGuard;
use RuntimeException;
use Throwable;

/**
 * Sends Octane's events by hand, to cover orders that are hard to cause on a server.
 * Compatibility with a real server is proven in the Runtime suite.
 */
final class OctaneLifecycleTest extends TestCase
{
    /** @var list<RequestMemoryReport> */
    private array $reports = [];

    /**
     * Turns off Octane's own listeners, which need a running server.
     *
     * @param Application $app
     */
    protected function defineEnvironment($app): void
    {
        $app->make(Repository::class)->set('octane.listeners', []);
    }

    protected function setUp(): void
    {
        parent::setUp();
        RecordingResetter::$calls = [];
        RecordingResetter::$fails = false;
        config()->set('worker-guard.resetters.register', ['a' => RecordingResetter::class]);
        Event::listen(function (RequestCompleted $event): void {
            $this->reports[] = $event->report;
        });
    }

    public function testDoesNothingUntilAWorkerStarts(): void
    {
        $this->receive();
        $this->release();

        self::assertFalse($this->application()->resolved(WorkerGuard::class));
    }

    public function testCleansUpOnceWhenOctaneReleasesTheRequest(): void
    {
        $this->startWorker();
        $request = $this->receive();
        $this->handled($request, new Response('ok'));
        event(new RequestTerminated($this->application(), $this->application(), $request, new Response('ok')));

        self::assertSame([], RecordingResetter::$calls);

        $this->release();
        $this->release();

        self::assertCount(1, RecordingResetter::$calls);
        self::assertCount(1, $this->reports);
        self::assertFalse($this->reports[0]->applicationFailed());
    }

    public function testAnotherOperationWithoutARequestIsIgnored(): void
    {
        $this->startWorker();
        event(new WorkerErrorOccurred(new RuntimeException('task'), $this->application()));
        $this->release();
        self::assertSame([], $this->reports);

        $this->receive();
        $this->release();

        self::assertFalse($this->reports[0]->applicationFailed());
    }

    #[DataProvider('responses')]
    public function testOnlyServerErrorsCountAsFailures(int $status, ?Throwable $exception, ?string $expected): void
    {
        $this->startWorker();
        $request = $this->receive();
        $response = new Response('', $status);

        if ($exception !== null) {
            $response->withException($exception);
        }

        $this->handled($request, $response);
        $this->release();

        self::assertSame($expected, $this->reports[0]->applicationExceptionClass);
    }

    /**
     * @return iterable<string, array{int, Throwable|null, string|null}>
     */
    public static function responses(): iterable
    {
        yield 'success' => [200, null, null];
        yield 'not found' => [404, new RuntimeException(), null];
        yield 'server error' => [500, new RuntimeException(), RuntimeException::class];
        yield 'server error without exception' => [503, null, null];
    }

    public function testWorkerErrorIsReportedAndNotCarriedOver(): void
    {
        $this->startWorker();
        $this->receive();
        event(new WorkerErrorOccurred(new LogicException('first'), $this->application()));
        event(new WorkerErrorOccurred(new RuntimeException('second'), $this->application()));
        $this->release();
        $this->receive();
        $this->release();

        self::assertSame(LogicException::class, $this->reports[0]->applicationExceptionClass);
        self::assertNull($this->reports[1]->applicationExceptionClass);
        self::assertTrue(RecordingResetter::$calls[0]->applicationFailed);
    }

    public function testARequestThatWasNeverReleasedDoesNotBlockTheNext(): void
    {
        $this->startWorker();
        $this->receive();
        $this->receive();
        self::assertCount(1, RecordingResetter::$calls);
        $this->release();

        self::assertSame([1, 2], array_map(
            static fn (RequestMemoryReport $report): int => $report->requestNumber,
            $this->reports,
        ));
        self::assertSame(LifecycleState::Idle, $this->guard()->lifecycle()->state());
    }

    private function startWorker(): void
    {
        event(new WorkerStarting($this->application()));
    }

    private function receive(): Request
    {
        $request = Request::create('/');
        event(new RequestReceived($this->application(), $this->application(), $request));

        return $request;
    }

    private function handled(Request $request, Response $response): void
    {
        event(new RequestHandled($this->application(), $request, $response));
    }

    private function release(): void
    {
        event(new OperationReleased($this->application()));
    }
}
