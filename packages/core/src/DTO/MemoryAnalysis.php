<?php

declare(strict_types=1);

namespace PHPWorkerGuard\DTO;

use PHPWorkerGuard\Exceptions\InvalidValue;

/**
 * What an analyzer concluded from a series of memory samples.
 */
final readonly class MemoryAnalysis
{
    /**
     * @param Severity            $severity       Overall severity.
     * @param MemoryMetric        $metric         The metric that was analyzed.
     * @param int                 $sampleCount    How many samples were considered.
     * @param int|null            $netGrowthBytes Change in memory after cleanup from the first sample to the last.
     *                                            Negative when memory shrank, null when it could not be measured.
     * @param list<MemoryPattern> $patterns       Detected patterns, without duplicates. Empty for normal fluctuation.
     * @param int|null            $growthBytes    Growth behind a growth pattern, or null without one.
     * @param int|null            $growthRequests How many requests that growth took, or null without one.
     *
     * @throws InvalidValue When the sample count is negative, a pattern is repeated, or a warning or critical result names no pattern.
     */
    public function __construct(
        public Severity $severity,
        public MemoryMetric $metric,
        public int $sampleCount,
        public ?int $netGrowthBytes,
        public array $patterns = [],
        public ?int $growthBytes = null,
        public ?int $growthRequests = null,
    ) {
        if ($sampleCount < 0) {
            throw InvalidValue::belowMinimum('sampleCount', 0, $sampleCount);
        }

        if ($severity !== Severity::Healthy && $patterns === []) {
            throw InvalidValue::unexplainedSeverity($severity->value);
        }

        $seen = [];

        foreach ($patterns as $pattern) {
            if (isset($seen[$pattern->value])) {
                throw InvalidValue::duplicate('patterns', $pattern->value);
            }

            $seen[$pattern->value] = true;
        }
    }
}
