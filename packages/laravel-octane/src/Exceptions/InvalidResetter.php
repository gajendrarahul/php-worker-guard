<?php

declare(strict_types=1);

namespace PHPWorkerGuard\LaravelOctane\Exceptions;

use InvalidArgumentException;
use PHPWorkerGuard\Contracts\StateResetter;
use PHPWorkerGuard\Exceptions\WorkerGuardException;

/**
 * The configuration registers something that is not a state resetter.
 */
final class InvalidResetter extends InvalidArgumentException implements WorkerGuardException
{
    /**
     * Creates the exception for the resetter's configured name and class.
     */
    public static function configured(string $name, string $class): self
    {
        return new self(sprintf(
            'Resetter "%s" must be a class that implements %s, got "%s".',
            $name,
            StateResetter::class,
            $class,
        ));
    }
}
