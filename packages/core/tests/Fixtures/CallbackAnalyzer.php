<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Fixtures;

use Closure;
use PHPWorkerGuard\Contracts\MemoryAnalyzer;
use PHPWorkerGuard\DTO\MemoryAnalysis;
use PHPWorkerGuard\DTO\MemorySample;

final readonly class CallbackAnalyzer implements MemoryAnalyzer
{
    /**
     * @param Closure(list<MemorySample>): MemoryAnalysis $callback
     */
    public function __construct(private Closure $callback)
    {
    }

    public function analyze(MemorySample ...$samples): MemoryAnalysis
    {
        return ($this->callback)(array_values($samples));
    }
}
