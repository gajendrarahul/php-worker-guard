<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Lifecycle;

use PHPWorkerGuard\DTO\RequestMemoryReport;
use PHPWorkerGuard\DTO\Severity;

/**
 * Counts the problems of one worker since it started. It keeps numbers only, never reports.
 */
final class DiagnosticStatistics
{
    private int $warnings = 0;

    private int $criticals = 0;

    private int $failedCleanups = 0;

    private int $guardFailures = 0;

    /**
     * Returns how many requests ended with warning severity.
     */
    public function warnings(): int
    {
        return $this->warnings;
    }

    /**
     * Returns how many requests ended with critical severity.
     */
    public function criticals(): int
    {
        return $this->criticals;
    }

    /**
     * Returns how many requests had at least one failed resetter.
     */
    public function failedCleanups(): int
    {
        return $this->failedCleanups;
    }

    /**
     * Returns how many failures happened inside the guard itself.
     */
    public function guardFailures(): int
    {
        return $this->guardFailures;
    }

    /**
     * Counts the outcome of a finished request.
     *
     * @internal Only the request lifecycle should call this.
     */
    public function record(RequestMemoryReport $report): void
    {
        $this->warnings += $report->analysis?->severity === Severity::Warning ? 1 : 0;
        $this->criticals += $report->analysis?->severity === Severity::Critical ? 1 : 0;
        $this->failedCleanups += $report->resets->hasFailures() ? 1 : 0;
        $this->guardFailures += count($report->guardFailures);
    }
}
