<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Contracts;

/**
 * Measures elapsed time.
 */
interface Clock
{
    /**
     * Returns a monotonic reading in nanoseconds.
     *
     * Only the difference between two readings has meaning. It is not a date, and it must never go backwards.
     */
    public function nanoseconds(): int;
}
