<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Reporting;

use PHPWorkerGuard\DTO\GuardFailure;
use PHPWorkerGuard\DTO\MemoryMetric;
use PHPWorkerGuard\DTO\MemoryPattern;
use PHPWorkerGuard\DTO\MemorySample;
use PHPWorkerGuard\DTO\MemorySnapshot;
use PHPWorkerGuard\DTO\RequestMemoryReport;
use PHPWorkerGuard\DTO\ResetResult;

/**
 * Turns a request report into plain data. Sizes are in bytes and durations in nanoseconds.
 */
final readonly class ReportFormatter
{
    /**
     * Returns the report as nested arrays of scalars. Keys are always present, with null for missing values.
     *
     * @return array<string, mixed>
     */
    public function toArray(RequestMemoryReport $report): array
    {
        return [
            'worker_id' => $report->workerId,
            'request_number' => $report->requestNumber,
            'duration_ns' => $report->durationNanoseconds,
            'application_exception' => $report->applicationExceptionClass,
            'severity' => $report->analysis?->severity->value,
            'memory' => $report->sample === null ? null : $this->memory($report->sample),
            'analysis' => $report->analysis === null ? null : [
                'metric' => $report->analysis->metric->value,
                'sample_count' => $report->analysis->sampleCount,
                'net_growth_bytes' => $report->analysis->netGrowthBytes,
                'growth_bytes' => $report->analysis->growthBytes,
                'growth_requests' => $report->analysis->growthRequests,
                'patterns' => array_map(
                    static fn (MemoryPattern $pattern): string => $pattern->value,
                    $report->analysis->patterns,
                ),
            ],
            'resetters' => [
                'executed' => array_map(static fn (ResetResult $result): array => [
                    'name' => $result->name,
                    'duration_ns' => $result->durationNanoseconds,
                    'failure_class' => $result->failureClass,
                    'failure_message' => $result->failureMessage,
                ], $report->resets->results),
                'skipped' => $report->resets->skipped,
            ],
            'guard_failures' => array_map(static fn (GuardFailure $failure): array => [
                'component' => $failure->component,
                'failure_class' => $failure->failureClass,
                'failure_message' => $failure->failureMessage,
            ], $report->guardFailures),
        ];
    }

    /**
     * Returns the report as one line of JSON. Bytes that are not valid UTF-8 are replaced.
     */
    public function toJson(RequestMemoryReport $report): string
    {
        return json_encode(
            $this->toArray($report),
            JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function memory(MemorySample $sample): array
    {
        return [
            'before' => $this->snapshot($sample->before),
            'after_application' => $this->snapshot($sample->afterApplication),
            'after_cleanup' => $this->snapshot($sample->afterCleanup),
            'application_delta_bytes' => $sample->applicationDelta(MemoryMetric::Used),
            'retained_delta_bytes' => $sample->retainedDelta(MemoryMetric::Used),
            'application_peak_increase_bytes' => $sample->applicationPeakIncrease(MemoryMetric::Used),
        ];
    }

    /**
     * @return array<string, int|null>
     */
    private function snapshot(MemorySnapshot $snapshot): array
    {
        return [
            'used_bytes' => $snapshot->usedBytes,
            'allocated_bytes' => $snapshot->allocatedBytes,
            'peak_used_bytes' => $snapshot->peakUsedBytes,
            'peak_allocated_bytes' => $snapshot->peakAllocatedBytes,
            'process_rss_bytes' => $snapshot->processRssBytes,
        ];
    }
}
