<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Contracts;

use PHPWorkerGuard\DTO\MemoryAnalysis;
use PHPWorkerGuard\DTO\MemorySample;

/**
 * Judges a series of memory samples from one worker.
 */
interface MemoryAnalyzer
{
    /**
     * Analyzes samples ordered from oldest to newest. The last one is the request that just finished.
     *
     * The result must depend only on the samples and the analyzer's own configuration.
     * No samples, or too few to judge, is a healthy result.
     */
    public function analyze(MemorySample ...$samples): MemoryAnalysis;
}
