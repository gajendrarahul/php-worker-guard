<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Fixtures;

use Closure;
use PHPWorkerGuard\Contracts\DiagnosticReporter;
use PHPWorkerGuard\DTO\RequestMemoryReport;

final readonly class CallbackReporter implements DiagnosticReporter
{
    /**
     * @param Closure(RequestMemoryReport): void $callback
     */
    public function __construct(private Closure $callback)
    {
    }

    public function report(RequestMemoryReport $report): void
    {
        ($this->callback)($report);
    }
}
