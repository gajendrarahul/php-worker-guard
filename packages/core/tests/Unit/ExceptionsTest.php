<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Unit;

use PHPUnit\Framework\TestCase;
use PHPWorkerGuard\DTO\LifecycleState;
use PHPWorkerGuard\Exceptions\DuplicateResetter;
use PHPWorkerGuard\Exceptions\InvalidLifecycleTransition;

final class ExceptionsTest extends TestCase
{
    public function testDuplicateResetterNamesTheResetter(): void
    {
        self::assertSame(
            'A state resetter named "user" is already registered.',
            DuplicateResetter::named('user')->getMessage(),
        );
    }

    public function testInvalidTransitionNamesBothStates(): void
    {
        $exception = InvalidLifecycleTransition::between(LifecycleState::Idle, LifecycleState::RequestFinalizing);

        self::assertSame(
            'Cannot move the request lifecycle from "idle" to "request_finalizing".',
            $exception->getMessage(),
        );
    }
}
