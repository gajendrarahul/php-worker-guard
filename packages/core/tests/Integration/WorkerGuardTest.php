<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Integration;

use PHPUnit\Framework\TestCase;
use PHPWorkerGuard\Configuration\WorkerGuardConfig;
use PHPWorkerGuard\Tests\Fixtures\CallbackResetter;
use PHPWorkerGuard\Tests\Fixtures\UnsafeUserContext;
use PHPWorkerGuard\WorkerGuard;

/**
 * Runs complete workers with the real clock and real memory counters.
 */
final class WorkerGuardTest extends TestCase
{
    public function testWorkersAreIsolatedFromEachOther(): void
    {
        $first = WorkerGuard::create();
        $second = WorkerGuard::create();
        $service = new UnsafeUserContext();
        $first->resetters()->register('user', new CallbackResetter(static fn () => $service->forget()));

        // The second worker starts and stays active while the first serves two requests.
        $second->lifecycle()->beginRequest();

        foreach (['alice', 'bob'] as $user) {
            $first->lifecycle()->beginRequest();
            self::assertSame('Hello ' . $user, $service->handle($user));
            $first->lifecycle()->endRequest();
            self::assertSame('Hello guest', $service->handle(null));
        }

        $report = $second->lifecycle()->endRequest();

        self::assertNotSame($first->context()->workerId, $second->context()->workerId);
        self::assertSame(2, $first->context()->requestCount());
        self::assertSame(1, $report->requestNumber);
        self::assertCount(2, $first->context()->history);
        self::assertCount(1, $second->context()->history);
        self::assertFalse($second->resetters()->has('user'));
    }

    public function testTheGuardItselfDoesNotLeak(): void
    {
        $guard = WorkerGuard::create(new WorkerGuardConfig(sampleSize: 10));
        $guard->resetters()->register('noop', new CallbackResetter(static function (): void {
        }));

        $this->serve($guard, 100);
        $before = memory_get_usage();
        $this->serve($guard, 5_000);
        $growth = memory_get_usage() - $before;

        self::assertLessThan(4096, $growth);
        self::assertCount(10, $guard->context()->history);
    }

    private function serve(WorkerGuard $guard, int $requests): void
    {
        for ($i = 0; $i < $requests; $i++) {
            $guard->lifecycle()->beginRequest();
            $guard->lifecycle()->endRequest();
        }
    }
}
