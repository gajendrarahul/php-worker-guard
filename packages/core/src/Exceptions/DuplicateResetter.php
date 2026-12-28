<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Exceptions;

use LogicException;

/**
 * A resetter was registered under a name that is already taken.
 */
final class DuplicateResetter extends LogicException implements WorkerGuardException
{
    /**
     * Creates the exception for the name that is already registered.
     */
    public static function named(string $name): self
    {
        return new self(sprintf('A state resetter named "%s" is already registered.', $name));
    }
}
