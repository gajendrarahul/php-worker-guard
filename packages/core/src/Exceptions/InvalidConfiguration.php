<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Exceptions;

use InvalidArgumentException;

/**
 * The configuration contains an option that is unknown or has an unusable value.
 */
final class InvalidConfiguration extends InvalidArgumentException implements WorkerGuardException
{
    /**
     * The option does not exist, for example because it is misspelled.
     */
    public static function unknownOption(string $option): self
    {
        return new self(sprintf('Unknown configuration option "%s".', $option));
    }

    /**
     * The option has a value of the wrong type.
     */
    public static function wrongType(string $option, string $expected, mixed $value): self
    {
        return new self(sprintf(
            'Configuration option "%s" must be of type %s, %s given.',
            $option,
            $expected,
            get_debug_type($value),
        ));
    }

    /**
     * The option is not one of the accepted values.
     *
     * @param list<string> $accepted
     */
    public static function notAccepted(string $option, array $accepted, string $value): self
    {
        return new self(sprintf(
            'Configuration option "%s" must be one of %s, got "%s".',
            $option,
            implode(', ', $accepted),
            $value,
        ));
    }

    /**
     * One option is larger than another option allows.
     */
    public static function exceeds(string $option, string $limit): self
    {
        return new self(sprintf('Configuration option "%s" must not be greater than "%s".', $option, $limit));
    }

    /**
     * The option is a number below the lowest value it accepts.
     */
    public static function belowMinimum(string $option, int $minimum, int $value): self
    {
        return new self(sprintf('Configuration option "%s" must be at least %d, got %d.', $option, $minimum, $value));
    }
}
