<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Fixtures;

use PHPWorkerGuard\Contracts\MemoryProvider;
use PHPWorkerGuard\Contracts\PeakMemoryResetter;
use PHPWorkerGuard\DTO\MemorySnapshot;
use RuntimeException;

/**
 * Memory whose size a test controls, and which can be told to fail.
 */
final class FakeMemory implements MemoryProvider, PeakMemoryResetter
{
    public int $used = 1_000;

    public int $peak = 1_000;

    public int $readings = 0;

    /** Number of the reading that throws, counted from 1. */
    public ?int $failAtReading = null;

    public function allocate(int $bytes): void
    {
        $this->used += $bytes;
        $this->peak = max($this->peak, $this->used);
    }

    public function snapshot(): MemorySnapshot
    {
        $this->readings++;

        if ($this->readings === $this->failAtReading) {
            throw new RuntimeException('Memory cannot be read.');
        }

        return new MemorySnapshot($this->used, $this->used, $this->peak, $this->peak);
    }

    public function resetPeak(): void
    {
        $this->peak = $this->used;
    }
}
