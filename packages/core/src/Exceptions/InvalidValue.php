<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Exceptions;

use InvalidArgumentException;

/**
 * A value object was given data that breaks its rules.
 */
final class InvalidValue extends InvalidArgumentException implements WorkerGuardException
{
    /**
     * An integer is below the lowest value its field accepts.
     */
    public static function belowMinimum(string $field, int $minimum, int $value): self
    {
        return new self(sprintf('%s must be at least %d, got %d.', $field, $minimum, $value));
    }

    /**
     * A required string is empty or contains only whitespace.
     */
    public static function blank(string $field): self
    {
        return new self(sprintf('%s must not be blank.', $field));
    }

    /**
     * The same entry appears more than once where entries must be unique.
     */
    public static function duplicate(string $field, string $value): self
    {
        return new self(sprintf('%s contains "%s" more than once.', $field, $value));
    }

    /**
     * A warning or critical analysis does not say what was detected.
     */
    public static function unexplainedSeverity(string $severity): self
    {
        return new self(sprintf('A %s analysis must name at least one memory pattern.', $severity));
    }
}
