<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Unit\Support;

use PHPUnit\Framework\TestCase;
use PHPWorkerGuard\Support\MonotonicClock;

final class MonotonicClockTest extends TestCase
{
    public function testNeverGoesBackwards(): void
    {
        $clock = new MonotonicClock();
        $previous = $clock->nanoseconds();

        for ($i = 0; $i < 100; $i++) {
            $current = $clock->nanoseconds();
            self::assertGreaterThanOrEqual($previous, $current);
            $previous = $current;
        }
    }
}
