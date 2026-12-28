<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Unit\DTO;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPWorkerGuard\DTO\MemoryMetric;
use PHPWorkerGuard\DTO\MemorySnapshot;
use PHPWorkerGuard\Exceptions\InvalidValue;

final class MemorySnapshotTest extends TestCase
{
    public function testReturnsTheReadingForEachMetric(): void
    {
        $snapshot = new MemorySnapshot(10, 20, 30, 40, 50);

        self::assertSame(10, $snapshot->bytes(MemoryMetric::Used));
        self::assertSame(20, $snapshot->bytes(MemoryMetric::Allocated));
        self::assertSame(50, $snapshot->bytes(MemoryMetric::Rss));
    }

    public function testUnavailableRssIsNullRatherThanZero(): void
    {
        self::assertNull((new MemorySnapshot(1, 2, 3, 4))->bytes(MemoryMetric::Rss));
        self::assertSame(0, (new MemorySnapshot(1, 2, 3, 4, 0))->bytes(MemoryMetric::Rss));
    }

    public function testReturnsThePeakForEachMetric(): void
    {
        $snapshot = new MemorySnapshot(10, 20, 30, 40, 50);

        self::assertSame(30, $snapshot->peakBytes(MemoryMetric::Used));
        self::assertSame(40, $snapshot->peakBytes(MemoryMetric::Allocated));
        self::assertNull($snapshot->peakBytes(MemoryMetric::Rss));
    }

    public function testOnlyRssIsProcessWide(): void
    {
        self::assertTrue(MemoryMetric::Rss->isProcessWide());
        self::assertFalse(MemoryMetric::Used->isProcessWide());
        self::assertFalse(MemoryMetric::Allocated->isProcessWide());
    }

    /**
     * @param array{int, int, int, int, int} $readings
     */
    #[DataProvider('negativeReadings')]
    public function testRejectsNegativeReadings(string $field, array $readings): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage($field . ' must be at least 0, got -1.');

        new MemorySnapshot(...$readings);
    }

    /**
     * @return iterable<string, array{string, array{int, int, int, int, int}}>
     */
    public static function negativeReadings(): iterable
    {
        yield 'used' => ['usedBytes', [-1, 0, 0, 0, 0]];
        yield 'allocated' => ['allocatedBytes', [0, -1, 0, 0, 0]];
        yield 'peak used' => ['peakUsedBytes', [0, 0, -1, 0, 0]];
        yield 'peak allocated' => ['peakAllocatedBytes', [0, 0, 0, -1, 0]];
        yield 'rss' => ['processRssBytes', [0, 0, 0, 0, -1]];
    }
}
