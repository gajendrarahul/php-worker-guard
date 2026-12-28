<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Integration;

use PHPUnit\Framework\TestCase;
use PHPWorkerGuard\DTO\ResetContext;
use PHPWorkerGuard\Registry\PrioritizedStateResetterRegistry;
use PHPWorkerGuard\Support\MonotonicClock;
use PHPWorkerGuard\Tests\Fixtures\CallbackResetter;
use PHPWorkerGuard\Tests\Fixtures\UnsafeUserContext;
use RuntimeException;

/**
 * Shows the problem the package exists for, and that a registered resetter solves it.
 */
final class StateLeakBetweenRequestsTest extends TestCase
{
    public function testWithoutAResetterTheNextRequestSeesThePreviousUser(): void
    {
        $service = new UnsafeUserContext();

        self::assertSame('Hello alice', $service->handle('alice'));
        self::assertSame('Hello alice', $service->handle(null));
    }

    public function testAResetterClearsTheUserEvenWhenAnotherResetterFails(): void
    {
        $service = new UnsafeUserContext();
        $registry = new PrioritizedStateResetterRegistry(new MonotonicClock());
        $registry->register(
            'broken',
            new CallbackResetter(static fn () => throw new RuntimeException('failed')),
            priority: 100,
        );
        $registry->register('user', new CallbackResetter(static fn () => $service->forget()));

        self::assertSame('Hello alice', $service->handle('alice'));
        $report = $registry->resetAll(new ResetContext('worker-1', 1));

        self::assertSame('Hello guest', $service->handle(null));
        self::assertCount(1, $report->failures());
    }
}
