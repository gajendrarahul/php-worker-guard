<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Fixtures;

use Closure;
use PHPWorkerGuard\Contracts\EventSubscriber;
use PHPWorkerGuard\Events\GuardEvent;

final readonly class CallbackSubscriber implements EventSubscriber
{
    /**
     * @param Closure(GuardEvent): void $callback
     */
    public function __construct(private Closure $callback)
    {
    }

    public function handle(GuardEvent $event): void
    {
        ($this->callback)($event);
    }
}
