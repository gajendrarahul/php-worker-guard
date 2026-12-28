<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Fixtures;

use Closure;
use PHPWorkerGuard\Contracts\StateResetter;
use PHPWorkerGuard\DTO\ResetContext;

final readonly class CallbackResetter implements StateResetter
{
    /**
     * @param Closure(ResetContext): void $callback
     */
    public function __construct(private Closure $callback)
    {
    }

    public function reset(ResetContext $context): void
    {
        ($this->callback)($context);
    }
}
