<?php

declare(strict_types=1);

namespace PHPWorkerGuard\DTO;

/**
 * How serious a memory analysis result is.
 */
enum Severity: string
{
    case Healthy = 'healthy';
    case Warning = 'warning';
    case Critical = 'critical';
}
