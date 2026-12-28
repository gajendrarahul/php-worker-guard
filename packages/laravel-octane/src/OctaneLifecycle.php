<?php

declare(strict_types=1);

namespace PHPWorkerGuard\LaravelOctane;

use Illuminate\Contracts\Events\Dispatcher;
use Laravel\Octane\Events\OperationReleased;
use Laravel\Octane\Events\RequestHandled;
use Laravel\Octane\Events\RequestReceived;
use Laravel\Octane\Events\WorkerErrorOccurred;
use PHPWorkerGuard\DTO\LifecycleState;
use PHPWorkerGuard\WorkerGuard;
use Throwable;

/**
 * Connects the guard of one worker to Octane's own events.
 *
 * A request begins at RequestReceived and ends at OperationReleased, which Octane sends after the
 * response, after an error, and once it no longer holds the request. RequestTerminated is not used,
 * because Octane does not send it when a request fails.
 */
final class OctaneLifecycle
{
    private ?Throwable $exception = null;

    /**
     * Creates the connection for one worker.
     */
    public function __construct(private readonly WorkerGuard $guard)
    {
    }

    /**
     * Starts listening. Call this once, when the worker starts.
     */
    public function subscribe(Dispatcher $events): void
    {
        $events->listen(RequestReceived::class, $this->requestReceived(...));
        $events->listen(RequestHandled::class, $this->requestHandled(...));
        $events->listen(WorkerErrorOccurred::class, $this->workerErrorOccurred(...));
        $events->listen(OperationReleased::class, $this->operationReleased(...));
    }

    private function requestReceived(): void
    {
        // An unfinished request must not make every later request fail, so finish it first.
        $this->finish();
        $this->guard->lifecycle()->beginRequest();
    }

    /**
     * Laravel turns exceptions into responses. Only server errors count as failures: a missing page
     * or invalid form input is also an exception, but nothing is wrong with the application.
     */
    private function requestHandled(RequestHandled $event): void
    {
        $exception = $event->response->exception ?? null;

        if ($exception instanceof Throwable && $event->response->getStatusCode() >= 500) {
            $this->remember($exception);
        }
    }

    private function workerErrorOccurred(WorkerErrorOccurred $event): void
    {
        $this->remember($event->exception);
    }

    /**
     * Octane also sends this event after tasks, ticks and static files, for which no request was started.
     */
    private function operationReleased(): void
    {
        $this->finish();
    }

    private function remember(Throwable $exception): void
    {
        if ($this->guard->lifecycle()->state() === LifecycleState::RequestActive) {
            $this->exception ??= $exception;
        }
    }

    private function finish(): void
    {
        if ($this->guard->lifecycle()->state() !== LifecycleState::RequestActive) {
            return;
        }

        $exception = $this->exception;
        $this->exception = null;
        $this->guard->lifecycle()->endRequest($exception);
    }
}
