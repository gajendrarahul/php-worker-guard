<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Contracts;

use PHPWorkerGuard\DTO\RequestMemoryReport;

/**
 * Sends finished request reports somewhere, such as a log or a metrics system.
 */
interface DiagnosticReporter
{
    /**
     * Handles one report. Called once per finished request, inside the worker, so it should be quick.
     */
    public function report(RequestMemoryReport $report): void;
}
