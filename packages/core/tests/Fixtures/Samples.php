<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Fixtures;

use PHPWorkerGuard\DTO\MemorySample;
use PHPWorkerGuard\DTO\MemorySnapshot;

/**
 * Builds the samples of a worker from its memory level after each request.
 */
final class Samples
{
    /**
     * @param list<int>      $used      Used memory after each request.
     * @param list<int>|null $allocated Allocated memory after each request, or constant when null.
     *
     * @return list<MemorySample>
     */
    public static function fromLevels(array $used, ?array $allocated = null): array
    {
        $samples = [];

        foreach ($used as $index => $level) {
            $previous = $used[max(0, $index - 1)];
            $reserved = $allocated[$index] ?? 1_000_000;
            $before = new MemorySnapshot($previous, $reserved, $previous, $reserved);
            $after = new MemorySnapshot($level, $reserved, max($previous, $level), $reserved);
            $samples[] = new MemorySample($index + 1, $before, $after, $after);
        }

        return $samples;
    }

    public static function withPeak(int $peakIncrease): MemorySample
    {
        $before = new MemorySnapshot(100, 100, 100, 100);
        $after = new MemorySnapshot(100, 100, 100 + $peakIncrease, 100);

        return new MemorySample(1, $before, $after, $after);
    }
}
