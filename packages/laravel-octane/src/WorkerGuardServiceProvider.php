<?php

declare(strict_types=1);

namespace PHPWorkerGuard\LaravelOctane;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Laravel\Octane\Events\WorkerStarting;
use PHPWorkerGuard\LaravelOctane\Console\DiagnoseCommand;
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
     * Connects the guard when an Octane worker starts. Nothing runs outside Octane.
     */
    public function boot(Dispatcher $events): void
    {
        $events->listen(WorkerStarting::class, static function (WorkerStarting $event) use ($events): void {
            // Octane copies the application for each request. The guard must come from the original,
            // or it would be created again for every request.
            (new OctaneLifecycle($event->app->make(WorkerGuard::class)))->subscribe($events);
        });

        if ($this->app->runningInConsole()) {
            $this->commands([DiagnoseCommand::class]);
            $this->publishes([
                __DIR__ . '/../config/worker-guard.php' => $this->app->configPath('worker-guard.php'),
            ], 'worker-guard-config');
        }
    }
}
