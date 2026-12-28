<?php

declare(strict_types=1);

namespace PHPWorkerGuard\LaravelOctane\Tests\Feature;

use Illuminate\Foundation\Application;
use Laravel\Octane\OctaneServiceProvider;
use Orchestra\Testbench\TestCase as TestbenchTestCase;
use PHPWorkerGuard\LaravelOctane\WorkerGuardServiceProvider;
use PHPWorkerGuard\WorkerGuard;

abstract class TestCase extends TestbenchTestCase
{
    /** @var list<string> */
    private array $deprecations = [];

    /**
     * Laravel hides deprecations from PHPUnit while an application exists, so those in src are collected here.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $source = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR;
        set_error_handler(function (int $level, string $message, string $file, int $line) use ($source): bool {
            if (str_starts_with($file, $source)) {
                $this->deprecations[] = "$message in $file:$line";
            }

            return true;
        }, E_DEPRECATED | E_USER_DEPRECATED);
    }

    protected function assertPostConditions(): void
    {
        self::assertSame([], $this->deprecations);
    }

    protected function tearDown(): void
    {
        restore_error_handler();
        parent::tearDown();
    }

    /**
     * @param Application $app
     *
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [OctaneServiceProvider::class, WorkerGuardServiceProvider::class];
    }

    protected function application(): Application
    {
        self::assertInstanceOf(Application::class, $this->app);

        return $this->app;
    }

    protected function guard(): WorkerGuard
    {
        return $this->application()->make(WorkerGuard::class);
    }
}
