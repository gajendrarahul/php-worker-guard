<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Events;

use PHPWorkerGuard\DTO\MemoryAnalysis;
use PHPWorkerGuard\DTO\MemorySample;

/**
 * The analysis of a request reached critical severity.
 */
final readonly class MemoryCritical implements GuardEvent
{
    /**
     * Creates the event.
     */
    public function __construct(
        public string $workerId,
        public MemorySample $sample,
        public MemoryAnalysis $analysis,
    ) {
    }
}
