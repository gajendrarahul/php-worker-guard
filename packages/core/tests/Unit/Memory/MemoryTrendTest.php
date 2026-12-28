<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Unit\Memory;

use PHPUnit\Framework\TestCase;
use PHPWorkerGuard\DTO\MemoryMetric;
use PHPWorkerGuard\DTO\MemorySample;
use PHPWorkerGuard\Memory\Monitoring\MemoryTrend;
use PHPWorkerGuard\Tests\Fixtures\Samples;

final class MemoryTrendTest extends TestCase
{
    public function testKeepsEverySampleOfAShortLife(): void
    {
        self::assertSame([5, 3, 4], self::levels([5, 3, 4]));
    }

    public function testMergesNeighboursIntoTheirLowPoints(): void
    {
        // 32 blocks of one request, then the 33rd merges them in pairs.
        $levels = range(1, 32);
        $levels[1] = 0;

        self::assertSame([0, ...range(3, 31, 2), 99], self::levels([...$levels, 99]));
    }

    public function testStaysSmallAndKeepsTheLowestSampleOfALongLife(): void
    {
        $kept = self::levels([...array_fill(0, 70_000, 50), 7, ...array_fill(0, 30_000, 50)]);

        self::assertLessThanOrEqual(32, count($kept));
        self::assertGreaterThan(16, count($kept));
        self::assertCount(1, array_keys($kept, 7, true));
    }

    public function testIgnoresSamplesWithoutAReadingForTheMetric(): void
    {
        self::assertSame([], self::levels([1, 2], MemoryMetric::Rss));
    }

    /**
     * @param list<int> $levels
     *
     * @return list<int>
     */
    private static function levels(array $levels, MemoryMetric $metric = MemoryMetric::Used): array
    {
        $trend = new MemoryTrend($metric);

        foreach (Samples::fromLevels($levels) as $sample) {
            $trend->record($sample);
        }

        return array_map(
            static fn (MemorySample $sample): int => $sample->afterCleanup->usedBytes,
            $trend->lowPoints(),
        );
    }
}
