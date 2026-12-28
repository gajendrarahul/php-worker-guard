<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Reporting;

use Closure;
use PHPWorkerGuard\Contracts\DiagnosticReporter;
use PHPWorkerGuard\DTO\MemoryMetric;
use PHPWorkerGuard\DTO\MemoryPattern;
use PHPWorkerGuard\DTO\RequestMemoryReport;
use PHPWorkerGuard\DTO\Severity;

/**
 * Writes each report to a log.
 *
 * It accepts the log method of any PSR-3 logger, so this package does not depend on psr/log:
 * new LogReporter($logger->log(...))
 */
final readonly class LogReporter implements DiagnosticReporter
{
    /**
     * @param Closure(string, string, array<string, mixed>): mixed $log Receives a PSR-3 level, message and context.
     */
    public function __construct(
        private Closure $log,
        private ReportFormatter $formatter = new ReportFormatter(),
    ) {
    }

    /**
     * Logs one report: critical or warning by severity, error for failures, and debug for everything else.
     */
    public function report(RequestMemoryReport $report): void
    {
        ($this->log)($this->level($report), $this->message($report), $this->formatter->toArray($report));
    }

    private function level(RequestMemoryReport $report): string
    {
        return match (true) {
            $report->analysis?->severity === Severity::Critical => 'critical',
            $report->resets->hasFailures(), $report->guardFailures !== [] => 'error',
            $report->analysis?->severity === Severity::Warning => 'warning',
            default => 'debug',
        };
    }

    private function message(RequestMemoryReport $report): string
    {
        $retained = $report->sample?->retainedDelta(MemoryMetric::Used);

        return sprintf(
            'Worker %s finished request %d in %.1f ms: %s, %d resetter failure(s), %d guard failure(s).',
            $report->workerId,
            $report->requestNumber,
            $report->durationNanoseconds / 1_000_000,
            $retained === null ? 'memory not measured' : sprintf('%+.1f KiB retained', $retained / 1024),
            count($report->resets->failures()),
            count($report->guardFailures),
        ) . $this->reason($report);
    }

    /**
     * Says in words what the analysis warns about.
     */
    private function reason(RequestMemoryReport $report): string
    {
        $analysis = $report->analysis;

        if ($analysis === null) {
            return '';
        }

        $reason = '';

        if ($analysis->growthBytes !== null) {
            $reason .= sprintf(
                ' Possible leak: memory grew by %.1f MiB over %d requests.',
                $analysis->growthBytes / 1024 ** 2,
                $analysis->growthRequests ?? 0,
            );
        }

        $peak = $report->sample?->applicationPeakIncrease($analysis->metric);

        if ($peak !== null && in_array(MemoryPattern::AbnormalRequestAllocation, $analysis->patterns, true)) {
            $reason .= sprintf(' This request needed %.1f MiB at its peak.', $peak / 1024 ** 2);
        }

        return $reason;
    }
}
