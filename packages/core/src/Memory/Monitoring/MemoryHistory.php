<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Memory\Monitoring;

use Countable;
use PHPWorkerGuard\DTO\MemoryMetric;
use PHPWorkerGuard\DTO\MemorySample;
use PHPWorkerGuard\Exceptions\InvalidValue;

/**
 * Keeps the most recent memory samples of one worker, up to a fixed number, and the low points of its whole life.
 *
 * Create one per worker instance. Sharing one between workers would mix their measurements.
 */
final class MemoryHistory implements Countable
{
    /** @var list<MemorySample> */
    private array $samples = [];

    private readonly MemoryTrend $trend;

    /**
     * @param int          $capacity How many samples to keep. The oldest is dropped when a new one does not fit.
     * @param MemoryMetric $metric   The metric whose low points are kept.
     *
     * @throws InvalidValue When the capacity is below 1.
     */
    public function __construct(private readonly int $capacity, MemoryMetric $metric = MemoryMetric::Used)
    {
        if ($capacity < 1) {
            throw InvalidValue::belowMinimum('capacity', 1, $capacity);
        }

        $this->trend = new MemoryTrend($metric);
    }

    /**
     * Adds the sample of the request that just finished.
     */
    public function record(MemorySample $sample): void
    {
        if (count($this->samples) === $this->capacity) {
            array_shift($this->samples);
        }

        $this->samples[] = $sample;
        $this->trend->record($sample);
    }

    /**
     * Replaces the newest sample after its memory was measured again.
     */
    public function replaceNewest(MemorySample $sample): void
    {
        array_pop($this->samples);
        $this->samples[] = $sample;
        $this->trend->correctNewest($sample);
    }

    /**
     * Returns the samples with the least memory from equal parts of the worker's life, oldest first.
     *
     * @return list<MemorySample>
     */
    public function lowPoints(): array
    {
        return $this->trend->lowPoints();
    }

    /**
     * Returns the kept samples, oldest first.
     *
     * @return list<MemorySample>
     */
    public function samples(): array
    {
        return $this->samples;
    }

    /**
     * Returns how many samples are kept now.
     */
    public function count(): int
    {
        return count($this->samples);
    }
}
