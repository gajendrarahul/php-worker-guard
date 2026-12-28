<?php

declare(strict_types=1);

namespace App;

use PHPWorkerGuard\Contracts\StateResetter;
use PHPWorkerGuard\DTO\ResetContext;
use RuntimeException;

final class UnsafeStateResetter implements StateResetter
{
    public function reset(ResetContext $context): void
    {
        UnsafeState::$user = null;
        UnsafeState::$resets++;

        if (UnsafeState::$failNextReset) {
            UnsafeState::$failNextReset = false;

            throw new RuntimeException('reset failed');
        }
    }
}
