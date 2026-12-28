<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Events;

use PHPWorkerGuard\DTO\ResetResult;

/**
 * A resetter threw.
 */
final readonly class ResetterFailed implements GuardEvent
{
    /**
     * Creates the event.
     */
    public function __construct(
        public string $workerId,
        public int $requestNumber,
        public ResetResult $result,
    ) {
    }
}
