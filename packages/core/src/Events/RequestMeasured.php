<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Events;

use PHPWorkerGuard\DTO\MemorySample;

/**
 * The memory of a request was measured, including after the resetters ran.
 */
final readonly class RequestMeasured implements GuardEvent
{
    /**
     * Creates the event.
     */
    public function __construct(
        public string $workerId,
        public MemorySample $sample,
    ) {
    }
}
