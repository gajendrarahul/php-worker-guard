<?php

declare(strict_types=1);

namespace PHPWorkerGuard\DTO;

use PHPWorkerGuard\Exceptions\InvalidValue;

/**
 * Memory readings taken at one moment, in bytes.
 */
final readonly class MemorySnapshot
{
    /**
     * @param int      $usedBytes          Memory in use by PHP code.
     * @param int      $allocatedBytes     Memory reserved by PHP's allocator.
     * @param int      $peakUsedBytes      Highest used memory since the last peak reset.
     * @param int      $peakAllocatedBytes Highest allocated memory since the last peak reset.
     * @param int|null $processRssBytes    Resident memory of the whole process, or null when it cannot be read.
     *
     * @throws InvalidValue When a reading is negative.
     */
    public function __construct(
        public int $usedBytes,
        public int $allocatedBytes,
        public int $peakUsedBytes,
        public int $peakAllocatedBytes,
        public ?int $processRssBytes = null,
    ) {
        $readings = [
            'usedBytes' => $usedBytes,
            'allocatedBytes' => $allocatedBytes,
            'peakUsedBytes' => $peakUsedBytes,
            'peakAllocatedBytes' => $peakAllocatedBytes,
            'processRssBytes' => $processRssBytes ?? 0,
        ];

        foreach ($readings as $field => $bytes) {
            if ($bytes < 0) {
                throw InvalidValue::belowMinimum($field, 0, $bytes);
            }
        }
    }

    /**
     * Returns the reading for a metric, or null when it was not available.
     */
    public function bytes(MemoryMetric $metric): ?int
    {
        return match ($metric) {
            MemoryMetric::Used => $this->usedBytes,
            MemoryMetric::Allocated => $this->allocatedBytes,
            MemoryMetric::Rss => $this->processRssBytes,
        };
    }

    /**
     * Returns the peak for a metric since the last peak reset.
     *
     * Always null for RSS, because PHP cannot reset or attribute a process-wide peak.
     */
    public function peakBytes(MemoryMetric $metric): ?int
    {
        return match ($metric) {
            MemoryMetric::Used => $this->peakUsedBytes,
            MemoryMetric::Allocated => $this->peakAllocatedBytes,
            MemoryMetric::Rss => null,
        };
    }
}
