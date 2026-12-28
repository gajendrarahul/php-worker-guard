<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Fixtures;

use PHPWorkerGuard\Contracts\Clock;

/**
 * A clock that moves only when a test tells it to.
 */
final class ManualClock implements Clock
{
    private int $now = 1_000;

    public function advance(int $nanoseconds): void
    {
        $this->now += $nanoseconds;
    }

    public function nanoseconds(): int
    {
        return $this->now;
    }
}
