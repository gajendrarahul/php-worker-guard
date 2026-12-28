<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Static state survives between Octane requests, so it needs a resetter.
 */
final class CurrentTenant
{
    public static ?int $id = null;
}
