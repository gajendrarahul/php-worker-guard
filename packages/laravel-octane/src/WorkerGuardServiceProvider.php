<?php

declare(strict_types=1);

namespace PHPWorkerGuard\LaravelOctane;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use PHPWorkerGuard\WorkerGuard;

/**
 * Registers the guard with Laravel. Laravel discovers this provider automatically.
 */
final class WorkerGuardServiceProvider extends ServiceProvider
{
    /**
     * Registers the configuration and the guard. Each worker has one guard for its whole life.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/worker-guard.php', 'worker-guard');

        $this->app->singleton(
            WorkerGuard::class,
            static fn (Application $app): WorkerGuard => (new WorkerGuardFactory($app))->create(),
        );
    }

    /**
     * Makes the configuration file publishable.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/worker-guard.php' => $this->app->configPath('worker-guard.php'),
            ], 'worker-guard-config');
        }
    }
}
