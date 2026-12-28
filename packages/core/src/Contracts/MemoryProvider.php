<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Contracts;

use PHPWorkerGuard\DTO\MemorySnapshot;

/**
 * Reads the current memory figures.
 */
interface MemoryProvider
{
    /**
     * Takes a reading without changing memory state: no peak reset and no garbage collection.
     *
     * Process RSS must be null, not zero, when it cannot be read.
     */
    public function snapshot(): MemorySnapshot;
}
