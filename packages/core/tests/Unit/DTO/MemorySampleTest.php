<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Unit\DTO;

use PHPUnit\Framework\TestCase;
use PHPWorkerGuard\DTO\MemoryMetric;
use PHPWorkerGuard\DTO\MemorySample;
use PHPWorkerGuard\DTO\MemorySnapshot;
use PHPWorkerGuard\Exceptions\InvalidValue;

final class MemorySampleTest extends TestCase
{
    public function testSeparatesApplicationGrowthFromRetainedMemory(): void
    {
        $sample = new MemorySample(
            1,
            new MemorySnapshot(100, 1000, 100, 1000, 5000),
            new MemorySnapshot(180, 1500, 250, 1500, 5600),
            new MemorySnapshot(110, 1200, 250, 1500, 5100),
        );

        self::assertSame(80, $sample->applicationDelta(MemoryMetric::Used));
        self::assertSame(500, $sample->applicationDelta(MemoryMetric::Allocated));
        self::assertSame(600, $sample->applicationDelta(MemoryMetric::Rss));
        self::assertSame(10, $sample->retainedDelta(MemoryMetric::Used));
        self::assertSame(200, $sample->retainedDelta(MemoryMetric::Allocated));
        self::assertSame(100, $sample->retainedDelta(MemoryMetric::Rss));
    }

    public function testDeltasCanBeNegative(): void
    {
        $sample = new MemorySample(
            1,
            new MemorySnapshot(100, 100, 100, 100),
            new MemorySnapshot(90, 100, 100, 100),
            new MemorySnapshot(60, 100, 100, 100),
        );

        self::assertSame(-10, $sample->applicationDelta(MemoryMetric::Used));
        self::assertSame(-40, $sample->retainedDelta(MemoryMetric::Used));
        self::assertSame(0, $sample->retainedDelta(MemoryMetric::Allocated));
    }

    public function testDeltaIsNullWhenEitherReadingIsUnavailable(): void
    {
        $with = new MemorySnapshot(1, 1, 1, 1, 100);
        $without = new MemorySnapshot(1, 1, 1, 1);

        self::assertNull((new MemorySample(1, $with, $without, $with))->applicationDelta(MemoryMetric::Rss));
        self::assertNull((new MemorySample(1, $without, $with, $with))->retainedDelta(MemoryMetric::Rss));
    }

    public function testPeakIncreaseIgnoresCleanupAndCountsFreedMemory(): void
    {
        $sample = new MemorySample(
            1,
            new MemorySnapshot(100, 1000, 100, 1000, 5000),
            new MemorySnapshot(100, 1000, 250, 1500, 5000),
            new MemorySnapshot(100, 1000, 900, 9000, 5000),
        );

        self::assertSame(150, $sample->applicationPeakIncrease(MemoryMetric::Used));
        self::assertSame(500, $sample->applicationPeakIncrease(MemoryMetric::Allocated));
        self::assertNull($sample->applicationPeakIncrease(MemoryMetric::Rss));
    }

    public function testRequestNumbersStartAtOne(): void
    {
        $snapshot = new MemorySnapshot(1, 1, 1, 1);

        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('requestNumber must be at least 1, got 0.');

        new MemorySample(0, $snapshot, $snapshot, $snapshot);
    }
}
