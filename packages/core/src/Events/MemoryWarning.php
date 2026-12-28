<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Events;

use PHPWorkerGuard\DTO\MemoryAnalysis;
use PHPWorkerGuard\DTO\MemorySample;

/**
 * The analysis of a request reached warning severity.
 */
final readonly class MemoryWarning implements GuardEvent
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
