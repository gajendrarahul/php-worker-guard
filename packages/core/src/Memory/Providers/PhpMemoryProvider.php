<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Memory\Providers;

use PHPWorkerGuard\Contracts\MemoryProvider;
use PHPWorkerGuard\DTO\MemorySnapshot;

/**
 * Reads memory figures from PHP itself, and optionally process RSS from Linux.
 */
final readonly class PhpMemoryProvider implements MemoryProvider
{
    /**
     * @param LinuxRssReader|null $rss Pass a reader to include process RSS. Without one, RSS is always null.
     */
    public function __construct(private ?LinuxRssReader $rss = null)
    {
    }

    /**
     * Takes a reading without changing memory state.
     */
    public function snapshot(): MemorySnapshot
    {
        // PHP's figures come first, because reading RSS allocates memory of its own.
        $used = memory_get_usage(false);
        $allocated = memory_get_usage(true);
        $peakUsed = memory_get_peak_usage(false);
        $peakAllocated = memory_get_peak_usage(true);

        return new MemorySnapshot($used, $allocated, $peakUsed, $peakAllocated, $this->rss?->bytes());
    }
}
