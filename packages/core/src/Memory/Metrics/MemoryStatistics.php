<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Memory\Metrics;

use PHPWorkerGuard\DTO\MemoryMetric;
use PHPWorkerGuard\DTO\MemorySample;

/**
 * Summarizes one metric over a window of samples. All levels are those measured after cleanup.
 */
final readonly class MemoryStatistics
{
    /** Fewest samples from which a trend can be read: two for each part of the window. */
    public const MINIMUM_TREND_SAMPLES = 2 * self::PARTS;

    private const PARTS = 4;

    private function __construct(
        /** How many samples had a reading for the metric. */
        public int $sampleCount,
        /** Lowest level, or null without samples. */
        public ?int $minimumBytes,
        /** Highest level, or null without samples. */
        public ?int $maximumBytes,
        /** Last level minus first level, or null without samples. */
        public ?int $netGrowthBytes,
        /** How many of the newest requests in a row each ended with more memory than they started with. */
        public int $consecutivePositiveDeltas,
        /** Growth that continued throughout the window, or 0 when there was none. */
        public int $sustainedGrowthBytes,
    ) {
    }

    /**
     * Calculates the statistics. Samples without a reading for the metric are left out.
     *
     * @param list<MemorySample> $samples Oldest first.
     */
    public static function of(MemoryMetric $metric, array $samples): self
    {
        $levels = [];
        $positive = 0;

        foreach ($samples as $sample) {
            $level = $sample->afterCleanup->bytes($metric);

            if ($level === null) {
                continue;
            }

            $levels[] = $level;
            $positive = $sample->retainedDelta($metric) > 0 ? $positive + 1 : 0;
        }

        if ($levels === []) {
            return new self(0, null, null, null, 0, 0);
        }

        return new self(
            count($levels),
            min($levels),
            max($levels),
            $levels[count($levels) - 1] - $levels[0],
            $positive,
            self::sustainedGrowth($levels),
        );
    }

    /**
     * Compares the lowest level of each quarter of the window.
     *
     * A leak raises that floor in every quarter. A spike does not raise it, warming up stops raising it,
     * and loading a cache once raises it in a single jump. So growth counts only when every quarter is
     * higher than the one before, and no single rise makes up more than half of the total.
     *
     * @param non-empty-list<int> $levels
     */
    private static function sustainedGrowth(array $levels): int
    {
        $count = count($levels);

        if ($count < self::MINIMUM_TREND_SAMPLES) {
            return 0;
        }

        $floors = [];

        for ($part = 0; $part < self::PARTS; $part++) {
            $start = intdiv($part * $count, self::PARTS);
            $end = intdiv(($part + 1) * $count, self::PARTS);
            $floors[] = min([$levels[$start], ...array_slice($levels, $start, $end - $start)]);
        }

        $total = $floors[self::PARTS - 1] - $floors[0];

        for ($part = 1; $part < self::PARTS; $part++) {
            $rise = $floors[$part] - $floors[$part - 1];

            if ($rise <= 0 || $rise * 2 > $total) {
                return 0;
            }
        }

        return $total;
    }
}
