<?php

declare(strict_types=1);

namespace PHPWorkerGuard\LaravelOctane\Tests\Fixtures;

use PHPWorkerGuard\Contracts\StateResetter;
use PHPWorkerGuard\DTO\ResetContext;
use RuntimeException;

final class RecordingResetter implements StateResetter
{
    /** @var list<ResetContext> */
    public static array $calls = [];

    public static bool $fails = false;

    public function reset(ResetContext $context): void
    {
        self::$calls[] = $context;

        if (self::$fails) {
            throw new RuntimeException('reset failed');
        }
    }
}
