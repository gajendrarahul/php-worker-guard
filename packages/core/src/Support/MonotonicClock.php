<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Support;

use PHPWorkerGuard\Contracts\Clock;

/**
 * Reads the system's monotonic timer, which clock changes do not affect.
 */
final readonly class MonotonicClock implements Clock
{
    /**
     * Returns a monotonic reading in nanoseconds.
     */
    public function nanoseconds(): int
    {
        return (int) hrtime(true);
    }
}
