<?php

declare(strict_types=1);

namespace PHPWorkerGuard\DTO;

/**
 * Where a worker is in its request cycle: idle, active, finalizing, then idle again.
 */
enum LifecycleState: string
{
    case Idle = 'idle';
    case RequestActive = 'request_active';
    case RequestFinalizing = 'request_finalizing';
}
