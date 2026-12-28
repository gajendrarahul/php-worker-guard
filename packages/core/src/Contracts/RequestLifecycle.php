<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Contracts;

use PHPWorkerGuard\DTO\LifecycleState;
use PHPWorkerGuard\DTO\RequestMemoryReport;
use PHPWorkerGuard\Exceptions\InvalidLifecycleTransition;
use Throwable;

/**
 * Tracks one worker through its requests, one request at a time.
 */
interface RequestLifecycle
{
    /**
     * Starts a request: resets the memory peak and takes the first readings.
     *
     * @throws InvalidLifecycleTransition When a request is already active or being finalized.
     */
    public function beginRequest(): void;

    /**
     * Finishes the request: measures, runs the resetters, measures again, then analyzes and reports.
     *
     * Failures of resetters, reporters and other parts of the guard are recorded in the returned
     * report, not thrown, so calling this from a
     * finally block cannot replace an application exception. The lifecycle is idle again afterwards,
     * whatever happened during cleanup.
     *
     * @param Throwable|null $exception The exception that ended the request, if any. It is not retained or rethrown.
     *
     * @throws InvalidLifecycleTransition When no request is active.
     */
    public function endRequest(?Throwable $exception = null): RequestMemoryReport;

    /**
     * Returns the current state.
     */
    public function state(): LifecycleState;
}
