<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Events;

use PHPWorkerGuard\DTO\RequestMemoryReport;

/**
 * A request is finished and its report is ready.
 */
final readonly class RequestCompleted implements GuardEvent
{
    /**
     * Creates the event.
     */
    public function __construct(
        public RequestMemoryReport $report,
    ) {
    }
}
