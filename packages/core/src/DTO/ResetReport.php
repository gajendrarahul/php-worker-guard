<?php

declare(strict_types=1);

namespace PHPWorkerGuard\DTO;

use PHPWorkerGuard\Exceptions\InvalidValue;

/**
 * The outcome of one cleanup run, covering every registered resetter.
 */
final readonly class ResetReport
{
    /**
     * @param list<ResetResult> $results Results in the order the resetters ran.
     * @param list<string>      $skipped Names of resetters that did not run because an earlier one failed.
     *
     * @throws InvalidValue When a resetter appears more than once.
     */
    public function __construct(
        public array $results = [],
        public array $skipped = [],
    ) {
        $seen = [];

        foreach ([...array_map(static fn (ResetResult $result): string => $result->name, $results), ...$skipped] as $name) {
            if (isset($seen[$name])) {
                throw InvalidValue::duplicate('resetters', $name);
            }

            $seen[$name] = true;
        }
    }

    /**
     * Returns the results of the resetters that threw, in the order they ran.
     *
     * @return list<ResetResult>
     */
    public function failures(): array
    {
        return array_values(array_filter(
            $this->results,
            static fn (ResetResult $result): bool => $result->hasFailed(),
        ));
    }

    /**
     * Whether at least one resetter threw.
     */
    public function hasFailures(): bool
    {
        return $this->failures() !== [];
    }

    /**
     * Total time spent inside resetters.
     */
    public function durationNanoseconds(): int
    {
        return array_sum(array_map(
            static fn (ResetResult $result): int => $result->durationNanoseconds,
            $this->results,
        ));
    }
}
