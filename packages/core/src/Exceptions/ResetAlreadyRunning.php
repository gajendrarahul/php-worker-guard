<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Exceptions;

use LogicException;

/**
 * A resetter tried to start another cleanup run from inside the current one.
 */
final class ResetAlreadyRunning extends LogicException implements WorkerGuardException
{
    /**
     * Creates the exception.
     */
    public static function create(): self
    {
        return new self('Cannot run the state resetters while they are already running.');
    }
}
