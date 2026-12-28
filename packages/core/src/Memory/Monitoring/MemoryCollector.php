<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Memory\Monitoring;

use PHPWorkerGuard\Contracts\MemoryProvider;
use PHPWorkerGuard\Contracts\PeakMemoryResetter;
use PHPWorkerGuard\DTO\MemorySample;
use PHPWorkerGuard\DTO\MemorySnapshot;

/**
 * Takes the three memory readings of a request and joins them into a sample.
 *
 * If a reading is missing, because the provider threw, the request has no sample.
 */
final class MemoryCollector
{
    private ?MemorySnapshot $before = null;

    private ?MemorySnapshot $afterApplication = null;

    /**
     * Creates a collector for one worker.
     */
    public function __construct(
        private readonly MemoryProvider $provider,
        private readonly PeakMemoryResetter $peak,
    ) {
    }

    /**
     * Resets the peak and takes the first reading. Any unfinished request is discarded.
     */
    public function start(): void
    {
        $this->discard();
        $this->peak->resetPeak();
        $this->before = $this->provider->snapshot();
    }

    /**
     * Takes the reading between the application and the resetters.
     */
    public function markApplicationFinished(): void
    {
        $this->afterApplication = $this->provider->snapshot();
    }

    /**
     * Takes the last reading and returns the sample, or null when an earlier reading is missing.
     */
    public function finish(int $requestNumber): ?MemorySample
    {
        $before = $this->before;
        $afterApplication = $this->afterApplication;
        $this->discard();

        if ($before === null || $afterApplication === null) {
            return null;
        }

        return new MemorySample($requestNumber, $before, $afterApplication, $this->provider->snapshot());
    }

    /**
     * Returns the sample with a new last reading.
     */
    public function measureAgain(MemorySample $sample): MemorySample
    {
        return new MemorySample(
            $sample->requestNumber,
            $sample->before,
            $sample->afterApplication,
            $this->provider->snapshot(),
        );
    }

    /**
     * Forgets the readings of an unfinished request.
     */
    public function discard(): void
    {
        $this->before = null;
        $this->afterApplication = null;
    }
}
