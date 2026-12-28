<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Lifecycle;

use PHPWorkerGuard\Configuration\WorkerGuardConfig;
use PHPWorkerGuard\Contracts\StateResetterRegistry;
use PHPWorkerGuard\DTO\LifecycleState;
use PHPWorkerGuard\Exceptions\InvalidLifecycleTransition;
use PHPWorkerGuard\Exceptions\InvalidValue;
use PHPWorkerGuard\Memory\Monitoring\MemoryHistory;

/**
 * Everything that belongs to one worker instance. Workers must never share a context.
 */
final class WorkerContext
{
    private LifecycleState $state = LifecycleState::Idle;

    private int $requestCount = 0;

    /** Counts of problems since the worker started. */
    public readonly DiagnosticStatistics $statistics;

    /**
     * @param string $workerId Unique per worker instance. A process ID is not enough, because
     *                         several worker threads can share one process.
     *
     * @throws InvalidValue When the worker ID is blank.
     */
    public function __construct(
        public readonly string $workerId,
        public readonly WorkerGuardConfig $config,
        public readonly StateResetterRegistry $resetters,
        public readonly MemoryHistory $history,
    ) {
        if (trim($workerId) === '') {
            throw InvalidValue::blank('workerId');
        }

        $this->statistics = new DiagnosticStatistics();
    }

    /**
     * Returns the current lifecycle state.
     */
    public function state(): LifecycleState
    {
        return $this->state;
    }

    /**
     * Returns how many requests this worker has started, including the active one.
     */
    public function requestCount(): int
    {
        return $this->requestCount;
    }

    /**
     * Moves to the next lifecycle state, and counts the request when one becomes active.
     *
     * @internal Only the request lifecycle should call this.
     *
     * @throws InvalidLifecycleTransition When the move is not allowed from the current state.
     */
    public function transitionTo(LifecycleState $next): void
    {
        $allowed = match ($this->state) {
            LifecycleState::Idle => LifecycleState::RequestActive,
            LifecycleState::RequestActive => LifecycleState::RequestFinalizing,
            LifecycleState::RequestFinalizing => LifecycleState::Idle,
        };

        if ($next !== $allowed) {
            throw InvalidLifecycleTransition::between($this->state, $next);
        }

        $this->state = $next;

        if ($next === LifecycleState::RequestActive) {
            $this->requestCount++;
        }
    }
}
