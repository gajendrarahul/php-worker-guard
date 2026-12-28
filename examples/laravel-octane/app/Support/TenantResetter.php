<?php

declare(strict_types=1);

namespace App\Support;

use PHPWorkerGuard\Contracts\StateResetter;
use PHPWorkerGuard\DTO\ResetContext;

final class TenantResetter implements StateResetter
{
    public function reset(ResetContext $context): void
    {
        CurrentTenant::$id = null;
    }
}
