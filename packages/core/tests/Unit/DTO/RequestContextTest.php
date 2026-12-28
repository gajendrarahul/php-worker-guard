<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Unit\DTO;

use PHPUnit\Framework\TestCase;
use PHPWorkerGuard\DTO\MemoryAnalysis;
use PHPWorkerGuard\DTO\MemoryMetric;
use PHPWorkerGuard\DTO\MemorySample;
use PHPWorkerGuard\DTO\MemorySnapshot;
use PHPWorkerGuard\DTO\RequestMemoryReport;
use PHPWorkerGuard\DTO\ResetContext;
use PHPWorkerGuard\DTO\ResetReport;
use PHPWorkerGuard\DTO\Severity;
use PHPWorkerGuard\Exceptions\InvalidValue;

/**
 * Covers the two DTOs that identify a worker and request: ResetContext and RequestMemoryReport.
 */
final class RequestContextTest extends TestCase
{
    public function testContextKeepsItsValues(): void
    {
        $context = new ResetContext('worker-1', 3, true);

        self::assertSame('worker-1', $context->workerId);
        self::assertSame(3, $context->requestNumber);
        self::assertTrue($context->applicationFailed);
    }

    public function testContextRejectsBlankWorkerId(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('workerId must not be blank.');

        new ResetContext('  ', 1);
    }

    public function testContextRejectsRequestNumberBelowOne(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('requestNumber must be at least 1, got 0.');

        new ResetContext('worker-1', 0);
    }

    public function testReportKeepsItsValues(): void
    {
        $report = self::report('worker-1', 42);

        self::assertSame('worker-1', $report->workerId);
        self::assertSame(1, $report->requestNumber);
        self::assertSame(42, $report->durationNanoseconds);
        self::assertSame(Severity::Healthy, $report->analysis?->severity);
        self::assertFalse($report->resets->hasFailures());
        self::assertFalse($report->applicationFailed());
        self::assertNull($report->applicationExceptionClass);
    }

    public function testReportNamesTheApplicationException(): void
    {
        $report = self::report('worker-1', 42, 'RuntimeException');

        self::assertTrue($report->applicationFailed());
        self::assertSame('RuntimeException', $report->applicationExceptionClass);
    }

    public function testReportRejectsBlankExceptionClass(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('applicationExceptionClass must not be blank.');

        self::report('worker-1', 1, '');
    }

    public function testReportRejectsBlankWorkerId(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('workerId must not be blank.');

        self::report('', 1);
    }

    public function testReportRejectsNegativeDuration(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('durationNanoseconds must be at least 0, got -1.');

        self::report('worker-1', -1);
    }

    private static function report(string $workerId, int $duration, ?string $exceptionClass = null): RequestMemoryReport
    {
        $snapshot = new MemorySnapshot(1, 1, 1, 1);

        return new RequestMemoryReport(
            $workerId,
            1,
            new MemorySample(1, $snapshot, $snapshot, $snapshot),
            $duration,
            new MemoryAnalysis(Severity::Healthy, MemoryMetric::Used, 1, 0),
            new ResetReport(),
            $exceptionClass,
        );
    }
}
