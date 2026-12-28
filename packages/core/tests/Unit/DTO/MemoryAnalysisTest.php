<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Unit\DTO;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPWorkerGuard\DTO\MemoryAnalysis;
use PHPWorkerGuard\DTO\MemoryMetric;
use PHPWorkerGuard\DTO\MemoryPattern;
use PHPWorkerGuard\DTO\Severity;
use PHPWorkerGuard\Exceptions\InvalidValue;

final class MemoryAnalysisTest extends TestCase
{
    public function testHealthyResultNeedsNoPattern(): void
    {
        self::assertSame([], (new MemoryAnalysis(Severity::Healthy, MemoryMetric::Used, 3, -20))->patterns);
    }

    public function testHealthyResultMayStillNoteAPattern(): void
    {
        $analysis = new MemoryAnalysis(Severity::Healthy, MemoryMetric::Used, 3, 10, [MemoryPattern::RepeatedPositiveDeltas]);

        self::assertSame([MemoryPattern::RepeatedPositiveDeltas], $analysis->patterns);
    }

    #[DataProvider('unhealthySeverities')]
    public function testUnhealthyResultMustSayWhatWasDetected(Severity $severity): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('A ' . $severity->value . ' analysis must name at least one memory pattern.');

        new MemoryAnalysis($severity, MemoryMetric::Used, 3, 10);
    }

    /**
     * @return iterable<string, array{Severity}>
     */
    public static function unhealthySeverities(): iterable
    {
        yield 'warning' => [Severity::Warning];
        yield 'critical' => [Severity::Critical];
    }

    public function testRejectsRepeatedPatterns(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('patterns contains "sustained_growth" more than once.');

        new MemoryAnalysis(Severity::Warning, MemoryMetric::Used, 3, 10, [MemoryPattern::SustainedGrowth, MemoryPattern::SustainedGrowth]);
    }

    public function testRejectsNegativeSampleCount(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('sampleCount must be at least 0, got -1.');

        new MemoryAnalysis(Severity::Healthy, MemoryMetric::Used, -1, null);
    }
}
