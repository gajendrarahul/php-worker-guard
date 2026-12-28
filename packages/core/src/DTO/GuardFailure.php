<?php

declare(strict_types=1);

namespace PHPWorkerGuard\DTO;

use Throwable;

/**
 * A failure inside the guard itself, such as a memory provider or reporter that threw.
 */
final readonly class GuardFailure
{
    private function __construct(
        public string $component,
        public string $failureClass,
        public string $failureMessage,
    ) {
    }

    /**
     * Records a failure. Only the class and message are kept, because a trace can retain request objects.
     */
    public static function in(string $component, Throwable $failure): self
    {
        return new self($component, get_debug_type($failure), $failure->getMessage());
    }
}
