<?php

declare(strict_types=1);

namespace App;

/**
 * Static state, which Octane cannot know about and does not reset.
 */
final class UnsafeState
{
    public static ?string $user = null;

    public static bool $failNextReset = false;

    public static int $resets = 0;

    /** @var list<string> */
    public static array $held = [];

    /** @var array<string, mixed>|null */
    public static ?array $previousReport = null;
}
