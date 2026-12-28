<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Unit\Memory;

use PHPUnit\Framework\TestCase;
use PHPWorkerGuard\DTO\MemorySample;
use PHPWorkerGuard\DTO\MemorySnapshot;
use PHPWorkerGuard\Exceptions\InvalidValue;
use PHPWorkerGuard\Memory\Monitoring\MemoryHistory;
use WeakReference;

final class MemoryHistoryTest extends TestCase
{
    public function testStartsEmpty(): void
    {
        $history = new MemoryHistory(3);

        self::assertCount(0, $history);
        self::assertSame([], $history->samples());
    }

    public function testKeepsOnlyTheNewestSamplesOldestFirst(): void
    {
        $history = new MemoryHistory(3);

        foreach (range(1, 1000) as $number) {
            $history->record(self::sample($number));
            self::assertCount(min($number, 3), $history);
        }

        self::assertSame([998, 999, 1000], array_map(
            static fn (MemorySample $sample): int => $sample->requestNumber,
            $history->samples(),
        ));
    }

    public function testReleasesAllButTheRecentSamplesAndLowPoints(): void
    {
        $history = new MemoryHistory(3);
        $references = [];

        foreach (range(1, 1000) as $number) {
            $sample = self::sample($number);
            $references[] = WeakReference::create($sample);
            $history->record($sample);
            unset($sample);
        }

        $alive = array_filter($references, static fn (WeakReference $sample): bool => $sample->get() !== null);

        self::assertLessThanOrEqual(3 + 32, count($alive));
    }

    public function testHistoriesDoNotShareSamples(): void
    {
        $first = new MemoryHistory(3);
        $second = new MemoryHistory(3);

        $first->record(self::sample(1));

        self::assertCount(1, $first);
        self::assertCount(0, $second);
    }

    public function testRejectsCapacityBelowOne(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('capacity must be at least 1, got 0.');

        new MemoryHistory(0);
    }

    private static function sample(int $number): MemorySample
    {
        $snapshot = new MemorySnapshot(1, 1, 1, 1);

        return new MemorySample($number, $snapshot, $snapshot, $snapshot);
    }
}
