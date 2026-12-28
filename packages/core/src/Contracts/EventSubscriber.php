<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Contracts;

use PHPWorkerGuard\Events\GuardEvent;

/**
 * Receives the events of one worker.
 */
interface EventSubscriber
{
    /**
     * Handles an event. Every subscriber receives every event, so ignore the ones you do not need.
     *
     * An exception thrown here is recorded in the request report and does not affect the application.
     */
    public function handle(GuardEvent $event): void;
}
