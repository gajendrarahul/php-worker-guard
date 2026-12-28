<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Contracts;

use PHPWorkerGuard\DTO\ResetContext;
use PHPWorkerGuard\DTO\ResetReport;
use PHPWorkerGuard\Exceptions\DuplicateResetter;
use PHPWorkerGuard\Exceptions\InvalidValue;
use PHPWorkerGuard\Exceptions\ResetAlreadyRunning;

/**
 * Holds the resetters of one worker and runs them in a fixed order.
 */
interface StateResetterRegistry
{
    /**
     * Adds a resetter.
     *
     * Higher priorities run first. Resetters with equal priority run in the order they were registered.
     *
     * @throws DuplicateResetter When the name is already registered.
     * @throws InvalidValue      When the name is blank.
     */
    public function register(string $name, StateResetter $resetter, int $priority = 0): void;

    /**
     * Removes a resetter and returns whether one was registered under that name.
     */
    public function unregister(string $name): bool;

    /**
     * Whether a resetter is registered under that name.
     */
    public function has(string $name): bool;

    /**
     * Returns the names of the registered resetters in the order they will run.
     *
     * @return list<string>
     */
    public function names(): array;

    /**
     * Runs the registered resetters and reports on every one of them.
     *
     * Exceptions thrown by resetters are recorded in the report, never thrown from here.
     * By default the remaining resetters still run after a failure. An implementation set to
     * stop at the first failure must list the ones it did not run as skipped.
     *
     * Resetters added or removed during a run take effect from the next run.
     *
     * @throws ResetAlreadyRunning When called from inside a resetter.
     */
    public function resetAll(ResetContext $context): ResetReport;
}
