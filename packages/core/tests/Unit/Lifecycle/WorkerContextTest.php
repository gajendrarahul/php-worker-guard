<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Unit\Lifecycle;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPWorkerGuard\Configuration\WorkerGuardConfig;
use PHPWorkerGuard\DTO\LifecycleState;
use PHPWorkerGuard\Exceptions\InvalidLifecycleTransition;
use PHPWorkerGuard\Exceptions\InvalidValue;
use PHPWorkerGuard\Lifecycle\WorkerContext;
use PHPWorkerGuard\Memory\Monitoring\MemoryHistory;
use PHPWorkerGuard\Registry\PrioritizedStateResetterRegistry;
use PHPWorkerGuard\Tests\Fixtures\ManualClock;

final class WorkerContextTest extends TestCase
{
    private const CYCLE = [LifecycleState::RequestActive, LifecycleState::RequestFinalizing, LifecycleState::Idle];

    public function testFollowsTheCycleAndCountsRequests(): void
    {
        $context = self::context('worker-1');

        foreach ([1, 2, 3] as $number) {
            foreach (self::CYCLE as $state) {
                $context->transitionTo($state);
                self::assertSame($state, $context->state());
                self::assertSame($number, $context->requestCount());
            }
        }
    }

    #[DataProvider('invalidTransitions')]
    public function testRefusesEveryOtherTransition(int $steps, LifecycleState $next): void
    {
        $context = self::context('worker-1');

        foreach (array_slice(self::CYCLE, 0, $steps) as $state) {
            $context->transitionTo($state);
        }

        $before = [$context->state(), $context->requestCount()];

        try {
            $context->transitionTo($next);
            self::fail('The transition must be refused.');
        } catch (InvalidLifecycleTransition) {
            self::assertSame($before, [$context->state(), $context->requestCount()]);
        }
    }

    /**
     * @return iterable<string, array{int, LifecycleState}>
     */
    public static function invalidTransitions(): iterable
    {
        yield 'idle to idle' => [0, LifecycleState::Idle];
        yield 'idle to finalizing' => [0, LifecycleState::RequestFinalizing];
        yield 'active to active' => [1, LifecycleState::RequestActive];
        yield 'active to idle' => [1, LifecycleState::Idle];
        yield 'finalizing to finalizing' => [2, LifecycleState::RequestFinalizing];
        yield 'finalizing to active' => [2, LifecycleState::RequestActive];
    }

    public function testRejectsBlankWorkerId(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('workerId must not be blank.');

        self::context(' ');
    }

    private static function context(string $workerId): WorkerContext
    {
        return new WorkerContext(
            $workerId,
            new WorkerGuardConfig(),
            new PrioritizedStateResetterRegistry(new ManualClock()),
            new MemoryHistory(1),
        );
    }
}
