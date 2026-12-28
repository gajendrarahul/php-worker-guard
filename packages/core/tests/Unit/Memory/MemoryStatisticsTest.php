<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Unit\Memory;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPWorkerGuard\DTO\MemoryMetric;
use PHPWorkerGuard\Memory\Metrics\MemoryStatistics;
use PHPWorkerGuard\Tests\Fixtures\Samples;

final class MemoryStatisticsTest extends TestCase
{
    public function testSummarizesLevels(): void
    {
        $statistics = MemoryStatistics::of(MemoryMetric::Used, Samples::fromLevels([50, 80, 20, 30, 40]));

        self::assertSame(5, $statistics->sampleCount);
        self::assertSame(20, $statistics->minimumBytes);
        self::assertSame(80, $statistics->maximumBytes);
        self::assertSame(-10, $statistics->netGrowthBytes);
        self::assertSame(2, $statistics->consecutivePositiveDeltas);
    }

    public function testMetricWithoutReadingsHasNoLevels(): void
    {
        $statistics = MemoryStatistics::of(MemoryMetric::Rss, Samples::fromLevels([50, 80]));

        self::assertSame(0, $statistics->sampleCount);
        self::assertNull($statistics->minimumBytes);
        self::assertNull($statistics->maximumBytes);
        self::assertNull($statistics->netGrowthBytes);
        self::assertSame(0, $statistics->consecutivePositiveDeltas);
        self::assertSame(0, $statistics->sustainedGrowthBytes);
    }

    public function testAnUnchangedRequestEndsASeriesOfPositiveDeltas(): void
    {
        $statistics = MemoryStatistics::of(MemoryMetric::Used, Samples::fromLevels([1, 2, 3, 4, 4]));

        self::assertSame(0, $statistics->consecutivePositiveDeltas);
    }

    /**
     * @param list<int> $levels
     */
    #[DataProvider('windows')]
    public function testTellsSustainedGrowthFromOtherShapes(int $expected, array $levels): void
    {
        self::assertSame(
            $expected,
            MemoryStatistics::of(MemoryMetric::Used, Samples::fromLevels($levels))->sustainedGrowthBytes,
        );
    }

    /**
     * @return iterable<string, array{int, list<int>}>
     */
    public static function windows(): iterable
    {
        yield 'steady leak' => [600, range(1000, 1700, 100)];
        yield 'leak in steps every other request' => [300, [100, 100, 200, 200, 300, 300, 400, 400]];
        yield 'leak hidden under spikes' => [300, [100, 900, 200, 950, 300, 900, 400, 990]];
        yield 'uneven number of samples' => [70, range(10, 100, 10)];
        yield 'too few samples' => [0, range(100, 700, 100)];
        yield 'constant' => [0, array_fill(0, 8, 100)];
        yield 'shrinking' => [0, range(800, 100, -100)];
        yield 'one spike' => [0, [100, 100, 100, 900, 100, 100, 100, 100]];
        yield 'spike in the last request' => [0, [100, 100, 100, 100, 100, 100, 100, 900]];
        yield 'sawtooth' => [0, [100, 200, 300, 400, 100, 200, 300, 400]];
        yield 'warming up, then stable' => [0, [100, 300, 500, 600, 650, 650, 650, 650]];
        yield 'cache loaded once' => [0, [100, 100, 100, 100, 900, 900, 900, 900]];
        yield 'cache loaded once on top of tiny growth' => [0, [100, 101, 102, 103, 904, 905, 906, 907]];
    }

    #[DataProvider('jumpPositions')]
    public function testASingleJumpNeverLooksSustained(int $position): void
    {
        $levels = [];

        foreach (range(0, 49) as $index) {
            $levels[] = 1_000_000 + $index * 10 + ($index >= $position ? 40_000_000 : 0);
        }

        self::assertLessThan(
            1_000,
            MemoryStatistics::of(MemoryMetric::Used, Samples::fromLevels($levels))->sustainedGrowthBytes,
        );
    }

    /**
     * @return iterable<int, array{int}>
     */
    public static function jumpPositions(): iterable
    {
        foreach (range(1, 49) as $position) {
            yield $position => [$position];
        }
    }
}
