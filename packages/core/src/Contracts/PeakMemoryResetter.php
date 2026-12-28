<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Contracts;

/**
 * Restarts peak-memory tracking, so that a peak belongs to one request.
 */
interface PeakMemoryResetter
{
    /**
     * Sets the recorded peak back to the current usage.
     *
     * This affects every other reader of PHP's peak memory in the same worker.
     */
    public function resetPeak(): void;
}
