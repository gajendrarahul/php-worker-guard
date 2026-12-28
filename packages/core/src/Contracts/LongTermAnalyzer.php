<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Contracts;

use PHPWorkerGuard\DTO\MemoryAnalysis;
use PHPWorkerGuard\DTO\MemorySample;

/**
 * An analyzer that also judges a worker's whole life, to find growth too slow to show in recent requests.
 */
interface LongTermAnalyzer extends MemoryAnalyzer
{
    /**
     * Adds what the worker's whole life shows to the analysis of its recent requests.
     *
     * @param MemoryAnalysis $recent       The result of analyze() for the same request.
     * @param MemorySample   ...$lowPoints The samples with the least memory from equal parts of the worker's
     *                                     life, oldest first.
     */
    public function analyzeLongTerm(MemoryAnalysis $recent, MemorySample ...$lowPoints): MemoryAnalysis;
}
