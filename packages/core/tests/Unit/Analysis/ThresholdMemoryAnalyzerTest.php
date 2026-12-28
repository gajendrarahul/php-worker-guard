<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Unit\Analysis;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPWorkerGuard\Analysis\ThresholdMemoryAnalyzer;
use PHPWorkerGuard\Configuration\WorkerGuardConfig;
use PHPWorkerGuard\DTO\MemoryAnalysis;
use PHPWorkerGuard\DTO\MemoryMetric;
use PHPWorkerGuard\DTO\MemoryPattern;
use PHPWorkerGuard\DTO\MemorySample;
use PHPWorkerGuard\DTO\MemorySnapshot;
use PHPWorkerGuard\DTO\Severity;
use PHPWorkerGuard\Tests\Fixtures\Samples;

/**
 * Settings in these tests: a history of 8, warning 1000, growth 2000, critical 5000, three positive deltas in a row.
 */
final class ThresholdMemoryAnalyzerTest extends TestCase
{
    public function testNoSamplesIsHealthy(): void
    {
        $analysis = self::analyze([]);

        self::assertSame(Severity::Healthy, $analysis->severity);
        self::assertSame(0, $analysis->sampleCount);
        self::assertNull($analysis->netGrowthBytes);
        self::assertSame([], $analysis->patterns);
    }

    #[DataProvider('requestSizes')]
    public function testJudgesTheMemoryOneRequestNeeded(int $bytes, Severity $severity): void
    {
        $analysis = self::analyze([Samples::withPeak($bytes)]);

        self::assertSame($severity, $analysis->severity);
        self::assertSame(
            $severity === Severity::Healthy ? [] : [MemoryPattern::AbnormalRequestAllocation],
            $analysis->patterns,
        );
    }

    /**
     * @return iterable<string, array{int, Severity}>
     */
    public static function requestSizes(): iterable
    {
        yield 'just below warning' => [999, Severity::Healthy];
        yield 'at warning' => [1000, Severity::Warning];
        yield 'just below critical' => [4999, Severity::Warning];
        yield 'at critical' => [5000, Severity::Critical];
    }

    public function testOnlyTheLatestRequestCanBeAbnormal(): void
    {
        $analysis = self::analyze([Samples::withPeak(9000), Samples::withPeak(10)]);

        self::assertSame(Severity::Healthy, $analysis->severity);
    }

    #[DataProvider('leaks')]
    public function testJudgesSustainedGrowth(int $bytesPerRequest, Severity $severity): void
    {
        $analysis = self::analyze(Samples::fromLevels(range(10_000, 10_000 + 7 * $bytesPerRequest, $bytesPerRequest)));

        self::assertSame($severity, $analysis->severity);
        self::assertSame($severity !== Severity::Healthy, in_array(
            MemoryPattern::SustainedGrowth,
            $analysis->patterns,
            true,
        ));
        self::assertSame(7 * $bytesPerRequest, $analysis->netGrowthBytes);
    }

    /**
     * Sustained growth over 8 samples is 6 times the growth per request.
     *
     * @return iterable<string, array{int, Severity}>
     */
    public static function leaks(): iterable
    {
        yield 'below growth threshold' => [333, Severity::Healthy];
        yield 'above growth threshold' => [334, Severity::Warning];
        yield 'below critical' => [833, Severity::Warning];
        yield 'above critical' => [834, Severity::Critical];
    }

    #[DataProvider('leaksInAPartlyFilledHistory')]
    public function testOnlyCriticalGrowthCountsBeforeTheHistoryIsFull(int $bytesPerRequest, Severity $severity): void
    {
        $used = Samples::fromLevels(range(10_000, 10_000 + 7 * $bytesPerRequest, $bytesPerRequest));

        self::assertSame($severity, self::analyze($used, sampleSize: 9)->severity);
    }

    /**
     * @return iterable<string, array{int, Severity}>
     */
    public static function leaksInAPartlyFilledHistory(): iterable
    {
        yield 'above growth threshold only' => [833, Severity::Healthy];
        yield 'above critical' => [834, Severity::Critical];
    }

    public function testRepeatedSmallGrowthIsNotedWithoutAWarning(): void
    {
        self::assertSame([], self::analyze(Samples::fromLevels([10, 11, 12]))->patterns);

        $analysis = self::analyze(Samples::fromLevels([10, 11, 12, 13]));

        self::assertSame([MemoryPattern::RepeatedPositiveDeltas], $analysis->patterns);
        self::assertSame(Severity::Healthy, $analysis->severity);
    }

    public function testAllocatedGrowthAloneIsAWarningAtMost(): void
    {
        $analysis = self::analyze(Samples::fromLevels(array_fill(0, 8, 10), range(10_000, 80_000, 10_000)));

        self::assertSame(Severity::Warning, $analysis->severity);
        self::assertSame([MemoryPattern::PersistentAllocatedGrowth], $analysis->patterns);
    }

    public function testHighButStableAllocatedMemoryIsHealthy(): void
    {
        $analysis = self::analyze(Samples::fromLevels(array_fill(0, 8, 10), array_fill(0, 8, 900_000_000)));

        self::assertSame(Severity::Healthy, $analysis->severity);
    }

    public function testAllocatedMetricReportsGrowthUnderOneName(): void
    {
        $analysis = self::analyze(
            Samples::fromLevels(array_fill(0, 8, 10), range(1_000, 3_800, 400)),
            MemoryMetric::Allocated,
        );

        self::assertSame(MemoryMetric::Allocated, $analysis->metric);
        self::assertSame([MemoryPattern::PersistentAllocatedGrowth], $analysis->patterns);
        self::assertSame(2_800, $analysis->netGrowthBytes);
    }

    public function testRssUsesItsChangeBecauseItHasNoPeak(): void
    {
        $sample = new MemorySample(
            1,
            new MemorySnapshot(1, 1, 1, 1, 10_000),
            new MemorySnapshot(1, 1, 9_999, 1, 11_000),
            new MemorySnapshot(1, 1, 9_999, 1, 11_000),
        );

        $analysis = self::analyze([$sample], MemoryMetric::Rss);

        self::assertSame(Severity::Warning, $analysis->severity);
        self::assertSame([MemoryPattern::AbnormalRequestAllocation], $analysis->patterns);
    }

    public function testUnavailableRssIsReportedAsZeroSamples(): void
    {
        $analysis = self::analyze(Samples::fromLevels(array_fill(0, 8, 10)), MemoryMetric::Rss);

        self::assertSame(0, $analysis->sampleCount);
        self::assertNull($analysis->netGrowthBytes);
    }

    /**
     * @param list<MemorySample> $samples
     */
    private static function analyze(
        array $samples,
        MemoryMetric $metric = MemoryMetric::Used,
        int $sampleSize = 8,
    ): MemoryAnalysis {
        $config = new WorkerGuardConfig(
            sampleSize: $sampleSize,
            memoryMetric: $metric,
            warningThresholdBytes: 1_000,
            criticalThresholdBytes: 5_000,
            growthThresholdBytes: 2_000,
            consecutiveSamples: 3,
        );

        return (new ThresholdMemoryAnalyzer($config))->analyze(...$samples);
    }
}
