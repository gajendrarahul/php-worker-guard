<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Memory\Providers;

use PHPWorkerGuard\Contracts\PeakMemoryResetter;

/**
 * Resets PHP's own peak-memory counters.
 */
final readonly class PhpPeakMemoryResetter implements PeakMemoryResetter
{
    /**
     * Sets both the used and the allocated peak back to current usage.
     */
    public function resetPeak(): void
    {
        memory_reset_peak_usage();
    }
}
