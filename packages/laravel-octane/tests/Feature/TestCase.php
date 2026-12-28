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
