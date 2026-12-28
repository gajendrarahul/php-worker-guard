<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Exceptions;

use LogicException;
use PHPWorkerGuard\DTO\LifecycleState;

/**
 * A lifecycle method was called in a state that does not allow it.
 */
final class InvalidLifecycleTransition extends LogicException implements WorkerGuardException
{
    /**
     * Creates the exception for the current state and the refused target state.
     */
    public static function between(LifecycleState $from, LifecycleState $to): self
    {
        return new self(sprintf('Cannot move the request lifecycle from "%s" to "%s".', $from->value, $to->value));
    }
}
