<?php

declare(strict_types=1);

namespace PHPWorkerGuard\LaravelOctane;

use Illuminate\Contracts\Events\Dispatcher;
use PHPWorkerGuard\Contracts\EventSubscriber;
use PHPWorkerGuard\Events\GuardEvent;

/**
 * Sends the guard's events through Laravel, so listeners can be registered with Event::listen().
 */
final readonly class LaravelEventForwarder implements EventSubscriber
{
    /**
     * Creates the forwarder.
     */
    public function __construct(private Dispatcher $events)
    {
    }

    /**
     * Dispatches the event under its class name.
     */
    public function handle(GuardEvent $event): void
    {
        $this->events->dispatch($event);
    }
}
