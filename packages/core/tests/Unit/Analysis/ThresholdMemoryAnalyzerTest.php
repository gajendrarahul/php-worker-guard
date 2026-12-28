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
     * @param list<int> $lowPoints
     */
    #[DataProvider('lives')]
    public function testJudgesGrowthOverTheWholeLife(array $lowPoints, Severity $severity, ?int $growth): void
    {
        $analysis = self::analyzeLongTerm(Samples::fromLevels($lowPoints));

        self::assertSame($severity, $analysis->severity);
        self::assertSame($growth === null ? [] : [MemoryPattern::SustainedGrowth], $analysis->patterns);
        self::assertSame($growth, $analysis->growthBytes);
        self::assertSame($growth === null ? null : 8, $analysis->growthRequests);
    }

    /**
     * @return iterable<string, array{list<int>, Severity, ?int}>
     */
    public static function lives(): iterable
    {
        yield 'no low points' => [[], Severity::Healthy, null];
        yield 'level' => [array_fill(0, 8, 9_000), Severity::Healthy, null];
        yield 'warmed up, then level' => [[0, 2_000, 4_000, 5_000, 6_000, 6_000, 6_000, 6_000], Severity::Healthy, null];
        yield 'just below the limit' => [range(0, 2_331, 333), Severity::Healthy, null];
        yield 'slow leak' => [range(0, 2_800, 400), Severity::Warning, 2_400];
        yield 'critical in total' => [range(0, 7_000, 1_000), Severity::Critical, 6_000];
    }

    public function testKeepsWhatTheRecentRequestsShowed(): void
    {
        $recent = self::analyze([Samples::withPeak(9_000)]);
        $lowPoints = Samples::fromLevels(range(0, 2_800, 400));

        $analysis = (new ThresholdMemoryAnalyzer(self::config()))->analyzeLongTerm($recent, ...$lowPoints);

        self::assertSame(Severity::Critical, $analysis->severity);
        self::assertSame(
            [MemoryPattern::AbnormalRequestAllocation, MemoryPattern::SustainedGrowth],
            $analysis->patterns,
        );
    }

    public function testReservedMemoryAloneIsNeverCriticalOverTheWholeLife(): void
    {
        $levels = range(1_000_000, 1_070_000, 10_000);
        $samples = Samples::fromLevels(array_fill(0, 8, 0), $levels);

        $analysis = self::analyzeLongTerm($samples, MemoryMetric::Allocated);

        self::assertSame(Severity::Warning, $analysis->severity);
        self::assertSame([MemoryPattern::PersistentAllocatedGrowth], $analysis->patterns);
    }

    /**
     * @param list<MemorySample> $lowPoints
     */
    private static function analyzeLongTerm(
        array $lowPoints,
        MemoryMetric $metric = MemoryMetric::Used,
    ): MemoryAnalysis {
        $recent = new MemoryAnalysis(Severity::Healthy, $metric, 8, 0);

        return (new ThresholdMemoryAnalyzer(self::config($metric)))->analyzeLongTerm($recent, ...$lowPoints);
    }

    /**
     * @param list<MemorySample> $samples
     */
    private static function analyze(
        array $samples,
        MemoryMetric $metric = MemoryMetric::Used,
        int $sampleSize = 8,
    ): MemoryAnalysis {
        return (new ThresholdMemoryAnalyzer(self::config($metric, $sampleSize)))->analyze(...$samples);
    }

    private static function config(
        MemoryMetric $metric = MemoryMetric::Used,
        int $sampleSize = 8,
    ): WorkerGuardConfig {
        return new WorkerGuardConfig(
            sampleSize: $sampleSize,
            memoryMetric: $metric,
            warningThresholdBytes: 1_000,
            criticalThresholdBytes: 5_000,
            growthThresholdBytes: 2_000,
            consecutiveSamples: 3,
        );
    }
}
