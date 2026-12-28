<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Analysis;

use PHPWorkerGuard\Configuration\WorkerGuardConfig;
use PHPWorkerGuard\Contracts\MemoryAnalyzer;
use PHPWorkerGuard\DTO\MemoryAnalysis;
use PHPWorkerGuard\DTO\MemoryMetric;
use PHPWorkerGuard\DTO\MemoryPattern;
use PHPWorkerGuard\DTO\MemorySample;
use PHPWorkerGuard\DTO\Severity;
use PHPWorkerGuard\Memory\Metrics\MemoryStatistics;

/**
 * Compares memory use with the configured thresholds.
 *
 * A pattern is a reason to investigate, not proof of a leak.
 */
final readonly class ThresholdMemoryAnalyzer implements MemoryAnalyzer
{
    /**
     * Creates an analyzer that uses the thresholds and metric of the configuration.
     */
    public function __construct(private WorkerGuardConfig $config)
    {
    }

    /**
     * Analyzes samples ordered from oldest to newest.
     */
    public function analyze(MemorySample ...$samples): MemoryAnalysis
    {
        $samples = array_values($samples);
        $metric = $this->config->memoryMetric;
        $statistics = MemoryStatistics::of($metric, $samples);
        $allocated = $metric === MemoryMetric::Allocated
            ? $statistics
            : MemoryStatistics::of(MemoryMetric::Allocated, $samples);

        $patterns = [];
        $warning = false;
        $critical = false;

        $requestBytes = $samples === [] ? 0 : $this->requestBytes($samples[count($samples) - 1]);

        if ($requestBytes >= $this->config->warningThresholdBytes) {
            $patterns[] = MemoryPattern::AbnormalRequestAllocation;
            $warning = true;
            $critical = $requestBytes >= $this->config->criticalThresholdBytes;
        }

        if (
            $metric !== MemoryMetric::Allocated
            && $statistics->sustainedGrowthBytes >= $this->growthLimit($statistics)
        ) {
            $patterns[] = MemoryPattern::SustainedGrowth;
            $warning = true;
            $critical = $critical || $statistics->sustainedGrowthBytes >= $this->config->criticalThresholdBytes;
        }

        // Reserved memory can grow through fragmentation alone, so by itself it is never critical.
        if ($allocated->sustainedGrowthBytes >= $this->growthLimit($allocated)) {
            $patterns[] = MemoryPattern::PersistentAllocatedGrowth;
            $warning = true;
        }

        // Small positive deltas are normal while caches fill, so this pattern does not raise the severity.
        if ($statistics->consecutivePositiveDeltas >= $this->config->consecutiveSamples) {
            $patterns[] = MemoryPattern::RepeatedPositiveDeltas;
        }

        return new MemoryAnalysis(
            match (true) {
                $critical => Severity::Critical,
                $warning => Severity::Warning,
                default => Severity::Healthy,
            },
            $metric,
            $statistics->sampleCount,
            $statistics->netGrowthBytes,
            $patterns,
        );
    }

    /**
     * Returns how much sustained growth is too much.
     *
     * Until the history is full, warming up looks the same as a leak. Only growth that is already
     * critical counts then, because a fast leak could exhaust the worker before the history fills.
     */
    private function growthLimit(MemoryStatistics $statistics): int
    {
        return $statistics->sampleCount >= $this->config->sampleSize
            ? $this->config->growthThresholdBytes
            : max($this->config->growthThresholdBytes, $this->config->criticalThresholdBytes);
    }

    /**
     * Returns how much memory the application needed for one request. RSS has no peak, so its change is used.
     */
    private function requestBytes(MemorySample $sample): int
    {
        $metric = $this->config->memoryMetric;

        return $sample->applicationPeakIncrease($metric) ?? $sample->applicationDelta($metric) ?? 0;
    }
}
