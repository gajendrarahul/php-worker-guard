<?php

declare(strict_types=1);

namespace PHPWorkerGuard\DTO;

/**
 * The memory measurements a snapshot can hold.
 */
enum MemoryMetric: string
{
    /** Memory in use by PHP code: memory_get_usage(false). */
    case Used = 'used';

    /** Memory PHP's allocator has reserved from the system, in chunks: memory_get_usage(true). */
    case Allocated = 'allocated';

    /** Resident memory of the whole operating-system process. */
    case Rss = 'rss';

    /**
     * Whether the metric covers the whole process, and so possibly several worker threads.
     */
    public function isProcessWide(): bool
    {
        return $this === self::Rss;
    }
}
