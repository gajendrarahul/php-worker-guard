<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Unit\Reporting;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPWorkerGuard\DTO\GuardFailure;
use PHPWorkerGuard\DTO\MemoryAnalysis;
use PHPWorkerGuard\DTO\MemoryMetric;
use PHPWorkerGuard\DTO\MemoryPattern;
use PHPWorkerGuard\DTO\MemorySample;
use PHPWorkerGuard\DTO\MemorySnapshot;
use PHPWorkerGuard\DTO\RequestMemoryReport;
use PHPWorkerGuard\DTO\ResetReport;
use PHPWorkerGuard\DTO\ResetResult;
use PHPWorkerGuard\DTO\Severity;
use PHPWorkerGuard\Reporting\LogReporter;
use PHPWorkerGuard\Reporting\ReportFormatter;
use PHPWorkerGuard\Tests\Fixtures\RecordingLogger;
use RuntimeException;

final class ReportingTest extends TestCase
{
    public function testArrayContainsTheWholeReport(): void
    {
        $before = ['used_bytes' => 100, 'allocated_bytes' => 200, 'peak_used_bytes' => 100,
            'peak_allocated_bytes' => 200, 'process_rss_bytes' => null];

        self::assertEquals([
            'worker_id' => 'worker-1',
            'request_number' => 3,
            'duration_ns' => 2_500_000,
            'application_exception' => 'LogicException',
            'severity' => 'warning',
            'memory' => [
                'before' => $before,
                'after_application' => ['used_bytes' => 5220, 'peak_used_bytes' => 6100] + $before,
                'after_cleanup' => ['used_bytes' => 2148, 'peak_used_bytes' => 6100] + $before,
                'application_delta_bytes' => 5120,
                'retained_delta_bytes' => 2048,
                'application_peak_increase_bytes' => 6000,
            ],
            'analysis' => [
                'metric' => 'used',
                'sample_count' => 3,
                'net_growth_bytes' => 77,
                'growth_bytes' => 33 * 1024 ** 2,
                'growth_requests' => 400,
                'patterns' => ['sustained_growth'],
            ],
            'resetters' => [
                'executed' => [
                    ['name' => 'a', 'duration_ns' => 5, 'failure_class' => null, 'failure_message' => null],
                    ['name' => 'b', 'duration_ns' => 6, 'failure_class' => 'RuntimeException',
                        'failure_message' => 'broken'],
                ],
                'skipped' => ['c'],
            ],
            'guard_failures' => [
                ['component' => 'memory', 'failure_class' => 'RuntimeException', 'failure_message' => 'unreadable'],
            ],
        ], (new ReportFormatter())->toArray(self::fullReport()));
    }

    public function testArrayKeepsItsKeysWhenNothingWasMeasured(): void
    {
        $array = (new ReportFormatter())->toArray(self::report(null));

        self::assertNull($array['memory']);
        self::assertNull($array['analysis']);
        self::assertNull($array['severity']);
        self::assertSame(['executed' => [], 'skipped' => []], $array['resetters']);
    }

    public function testJsonMatchesTheArray(): void
    {
        $formatter = new ReportFormatter();
        $report = self::fullReport();

        self::assertSame($formatter->toArray($report), json_decode($formatter->toJson($report), true));
    }

    public function testJsonSurvivesMessagesThatAreNotUtf8(): void
    {
        $report = self::report(null, new ResetReport([
            ResetResult::failed('a', 1, new RuntimeException("bad \xFF byte")),
        ]));

        self::assertStringContainsString("bad \u{FFFD} byte", (new ReportFormatter())->toJson($report));
    }

    #[DataProvider('levels')]
    public function testLogLevelFollowsTheWorstProblem(string $expected, RequestMemoryReport $report): void
    {
        $logger = new RecordingLogger();

        (new LogReporter($logger->log(...)))->report($report);

        self::assertCount(1, $logger->records);
        self::assertSame($expected, $logger->records[0]['level']);
        self::assertSame((new ReportFormatter())->toArray($report), $logger->records[0]['context']);
    }

    /**
     * @return iterable<string, array{string, RequestMemoryReport}>
     */
    public static function levels(): iterable
    {
        $failed = new ResetReport([ResetResult::failed('a', 1, new RuntimeException())]);
        $guard = [GuardFailure::in('memory', new RuntimeException())];

        yield 'not analyzed' => ['debug', self::report(null)];
        yield 'healthy' => ['debug', self::report(Severity::Healthy)];
        yield 'warning' => ['warning', self::report(Severity::Warning)];
        yield 'critical' => ['critical', self::report(Severity::Critical)];
        yield 'resetter failed' => ['error', self::report(Severity::Warning, $failed)];
        yield 'guard failed' => ['error', self::report(null, new ResetReport(), $guard)];
        yield 'critical with failures' => ['critical', self::report(Severity::Critical, $failed, $guard)];
    }

    public function testLogMessageIsReadable(): void
    {
        $logger = new RecordingLogger();
        $reporter = new LogReporter($logger->log(...));

        $reporter->report(self::fullReport());
        $reporter->report(self::report(null));

        self::assertSame(
            'Worker worker-1 finished request 3 in 2.5 ms: +2.0 KiB retained, '
            . '1 resetter failure(s), 1 guard failure(s). Possible leak: memory grew by 33.0 MiB over 400 requests.',
            $logger->records[0]['message'],
        );
        self::assertStringContainsString('memory not measured', $logger->records[1]['message']);
    }

    public function testLogMessageNamesTheSizeOfAnAbnormalRequest(): void
    {
        $logger = new RecordingLogger();
        $level = new MemorySnapshot(0, 0, 0, 0);
        $finished = new MemorySnapshot(0, 0, 12 * 1024 ** 2, 0);
        $patterns = [MemoryPattern::AbnormalRequestAllocation];

        (new LogReporter($logger->log(...)))->report(new RequestMemoryReport(
            'worker-1',
            1,
            new MemorySample(1, $level, $finished, $finished),
            0,
            new MemoryAnalysis(Severity::Warning, MemoryMetric::Used, 1, 0, $patterns),
            new ResetReport(),
        ));

        self::assertStringEndsWith(
            '0 guard failure(s). This request needed 12.0 MiB at its peak.',
            $logger->records[0]['message'],
        );
    }

    private static function fullReport(): RequestMemoryReport
    {
        return new RequestMemoryReport(
            'worker-1',
            3,
            new MemorySample(
                3,
                new MemorySnapshot(100, 200, 100, 200),
                new MemorySnapshot(5220, 200, 6100, 200),
                new MemorySnapshot(2148, 200, 6100, 200),
            ),
            2_500_000,
            new MemoryAnalysis(
                Severity::Warning,
                MemoryMetric::Used,
                3,
                77,
                [MemoryPattern::SustainedGrowth],
                33 * 1024 ** 2,
                400,
            ),
            new ResetReport([
                ResetResult::succeeded('a', 5),
                ResetResult::failed('b', 6, new RuntimeException('broken')),
            ], ['c']),
            'LogicException',
            [GuardFailure::in('memory', new RuntimeException('unreadable'))],
        );
    }

    /**
     * @param list<GuardFailure> $guardFailures
     */
    private static function report(
        ?Severity $severity,
        ResetReport $resets = new ResetReport(),
        array $guardFailures = [],
    ): RequestMemoryReport {
        $analysis = $severity === null
            ? null
            : new MemoryAnalysis($severity, MemoryMetric::Used, 1, 0, [MemoryPattern::SustainedGrowth]);

        return new RequestMemoryReport('worker-1', 1, null, 0, $analysis, $resets, null, $guardFailures);
    }
}
