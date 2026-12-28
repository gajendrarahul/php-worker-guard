<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Memory\Monitoring;

use PHPWorkerGuard\DTO\MemoryMetric;
use PHPWorkerGuard\DTO\MemorySample;

/**
 * Remembers the low points of memory over a worker's whole life, in a fixed amount of space.
 *
 * Each block of requests is represented by its sample with the least memory after cleanup. When the
 * blocks run out, neighbours are merged and every block covers twice as many requests from then on.
 */
final class MemoryTrend
{
    private const MAXIMUM_BLOCKS = 32;

    /** @var list<MemorySample> */
    private array $blocks = [];

    private int $requestsPerBlock = 1;

    private int $requestsInLastBlock = 0;

    /**
     * @param MemoryMetric $metric The metric that decides which sample is the lowest.
     */
    public function __construct(private readonly MemoryMetric $metric)
    {
    }

    /**
     * Adds the sample of the request that just finished. Without a reading for the metric it is left out.
     */
    public function record(MemorySample $sample): void
    {
        if ($sample->afterCleanup->bytes($this->metric) === null) {
            return;
        }

        if ($this->blocks !== [] && $this->requestsInLastBlock < $this->requestsPerBlock) {
            $this->requestsInLastBlock++;
            $this->blocks[] = $this->lowest(array_pop($this->blocks), $sample);

            return;
        }

        if (count($this->blocks) === self::MAXIMUM_BLOCKS) {
            $this->blocks = array_map(
                fn (array $pair): MemorySample => $this->lowest($pair[0], $pair[1]),
                array_chunk($this->blocks, 2),
            );
            $this->requestsPerBlock *= 2;
        }

        $this->blocks[] = $sample;
        $this->requestsInLastBlock = 1;
    }

    /**
     * Takes a second, lower measurement of the newest request into account.
     */
    public function correctNewest(MemorySample $sample): void
    {
        $newest = array_pop($this->blocks);

        if ($newest !== null) {
            $this->blocks[] = $this->lowest($newest, $sample);
        }
    }

    /**
     * Returns the lowest sample of each block, oldest first. The last block can be incomplete.
     *
     * @return list<MemorySample>
     */
    public function lowPoints(): array
    {
        return $this->blocks;
    }

    private function lowest(MemorySample $first, MemorySample $second): MemorySample
    {
        return $second->afterCleanup->bytes($this->metric) < $first->afterCleanup->bytes($this->metric)
            ? $second
            : $first;
    }
}
