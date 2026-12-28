<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Events;

/**
 * A request is about to run. Sent before the first memory reading.
 */
final readonly class RequestStarted implements GuardEvent
{
    /**
     * Creates the event.
     */
    public function __construct(
        public string $workerId,
        public int $requestNumber,
    ) {
    }
}
