<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Registry;

use PHPWorkerGuard\Contracts\Clock;
use PHPWorkerGuard\Contracts\StateResetter;
use PHPWorkerGuard\Contracts\StateResetterRegistry;
use PHPWorkerGuard\DTO\ResetContext;
use PHPWorkerGuard\DTO\ResetReport;
use PHPWorkerGuard\DTO\ResetResult;
use PHPWorkerGuard\Exceptions\DuplicateResetter;
use PHPWorkerGuard\Exceptions\InvalidValue;
use PHPWorkerGuard\Exceptions\ResetAlreadyRunning;
use Throwable;

/**
 * Runs resetters from the highest priority to the lowest, and in registration order within a priority.
 *
 * Create one per worker instance.
 */
final class PrioritizedStateResetterRegistry implements StateResetterRegistry
{
    /**
     * Kept in execution order.
     *
     * @var list<array{name: string, resetter: StateResetter, priority: int}>
     */
    private array $entries = [];

    private bool $running = false;

    /**
     * @param Clock $clock         Times each resetter.
     * @param bool  $stopOnFailure Skip the remaining resetters after a failure. This can leave state from one
     *                             request visible to the next, so it is off by default.
     */
    public function __construct(
        private readonly Clock $clock,
        private readonly bool $stopOnFailure = false,
    ) {
    }

    /**
     * Adds a resetter.
     *
     * @throws DuplicateResetter When the name is already registered.
     * @throws InvalidValue      When the name is blank.
     */
    public function register(string $name, StateResetter $resetter, int $priority = 0): void
    {
        if (trim($name) === '') {
            throw InvalidValue::blank('name');
        }

        if ($this->has($name)) {
            throw DuplicateResetter::named($name);
        }

        $this->entries[] = ['name' => $name, 'resetter' => $resetter, 'priority' => $priority];

        // Sorting is stable, so entries with equal priority stay in registration order.
        usort($this->entries, static fn (array $a, array $b): int => $b['priority'] <=> $a['priority']);
    }

    /**
     * Removes a resetter and returns whether one was registered under that name.
     */
    public function unregister(string $name): bool
    {
        foreach ($this->entries as $index => $entry) {
            if ($entry['name'] === $name) {
                array_splice($this->entries, $index, 1);

                return true;
            }
        }

        return false;
    }

    /**
     * Whether a resetter is registered under that name.
     */
    public function has(string $name): bool
    {
        return in_array($name, $this->names(), true);
    }

    /**
     * Returns the names of the registered resetters in the order they will run.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_column($this->entries, 'name');
    }

    /**
     * Runs the registered resetters and reports on every one of them.
     *
     * @throws ResetAlreadyRunning When called from inside a resetter.
     */
    public function resetAll(ResetContext $context): ResetReport
    {
        if ($this->running) {
            throw ResetAlreadyRunning::create();
        }

        $this->running = true;
        $results = [];
        $skipped = [];
        $stopped = false;

        try {
            // The loop works on a copy, so changes made by a resetter apply from the next run.
            foreach ($this->entries as $entry) {
                if ($stopped) {
                    $skipped[] = $entry['name'];

                    continue;
                }

                $result = $this->run($entry['name'], $entry['resetter'], $context);
                $results[] = $result;
                $stopped = $this->stopOnFailure && $result->hasFailed();
            }
        } finally {
            $this->running = false;
        }

        return new ResetReport($results, $skipped);
    }

    private function run(string $name, StateResetter $resetter, ResetContext $context): ResetResult
    {
        $startedAt = $this->clock->nanoseconds();

        try {
            $resetter->reset($context);
        } catch (Throwable $failure) {
            return ResetResult::failed($name, $this->elapsedSince($startedAt), $failure);
        }

        return ResetResult::succeeded($name, $this->elapsedSince($startedAt));
    }

    /**
     * A faulty clock must not stop the cleanup, so time that runs backwards counts as zero.
     */
    private function elapsedSince(int $startedAt): int
    {
        return max(0, $this->clock->nanoseconds() - $startedAt);
    }
}
