<?php

declare(strict_types=1);

namespace PHPWorkerGuard\DTO;

use PHPWorkerGuard\Exceptions\InvalidValue;
use Throwable;

/**
 * The outcome of running one resetter.
 */
final readonly class ResetResult
{
    private function __construct(
        public string $name,
        public int $durationNanoseconds,
        public ?string $failureClass,
        public ?string $failureMessage,
    ) {
        if (trim($name) === '') {
            throw InvalidValue::blank('name');
        }

        if ($durationNanoseconds < 0) {
            throw InvalidValue::belowMinimum('durationNanoseconds', 0, $durationNanoseconds);
        }
    }

    /**
     * Records a resetter that finished normally.
     *
     * @throws InvalidValue When the name is blank or the duration is negative.
     */
    public static function succeeded(string $name, int $durationNanoseconds): self
    {
        return new self($name, $durationNanoseconds, null, null);
    }

    /**
     * Records a resetter that threw.
     *
     * Only the class and message are kept, because a trace can retain request objects.
     * The message is copied unchanged and may be logged, so it must not contain secrets.
     *
     * @throws InvalidValue When the name is blank or the duration is negative.
     */
    public static function failed(string $name, int $durationNanoseconds, Throwable $failure): self
    {
        return new self($name, $durationNanoseconds, get_debug_type($failure), $failure->getMessage());
    }

    /**
     * Whether the resetter threw.
     */
    public function hasFailed(): bool
    {
        return $this->failureClass !== null;
    }
}
