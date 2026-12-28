<?php

declare(strict_types=1);

namespace PHPWorkerGuard\DTO;

use PHPWorkerGuard\Exceptions\InvalidValue;

/**
 * The memory readings of one request. This is what memory history stores and analyzers read.
 */
final readonly class MemorySample
{
    /**
     * @param int            $requestNumber    Position of the request in its worker, starting at 1.
     * @param MemorySnapshot $before           Taken before the application ran, after the peak reset.
     * @param MemorySnapshot $afterApplication Taken after the application ran, before the resetters.
     * @param MemorySnapshot $afterCleanup     Taken after the resetters ran.
     *
     * @throws InvalidValue When the request number is below 1.
     */
    public function __construct(
        public int $requestNumber,
        public MemorySnapshot $before,
        public MemorySnapshot $afterApplication,
        public MemorySnapshot $afterCleanup,
    ) {
        if ($requestNumber < 1) {
            throw InvalidValue::belowMinimum('requestNumber', 1, $requestNumber);
        }
    }

    /**
     * Bytes the application left behind before cleanup. Negative when memory shrank.
     *
     * Returns null when either reading is unavailable.
     */
    public function applicationDelta(MemoryMetric $metric): ?int
    {
        return self::difference($this->before, $this->afterApplication, $metric);
    }

    /**
     * Bytes still held after cleanup. Negative when memory shrank.
     *
     * Returns null when either reading is unavailable.
     */
    public function retainedDelta(MemoryMetric $metric): ?int
    {
        return self::difference($this->before, $this->afterCleanup, $metric);
    }

    /**
     * How far memory rose above its starting point while the application ran, even if it was freed again.
     *
     * Returns null for RSS, which has no per-request peak.
     */
    public function applicationPeakIncrease(MemoryMetric $metric): ?int
    {
        $start = $this->before->bytes($metric);
        $peak = $this->afterApplication->peakBytes($metric);

        return $start === null || $peak === null ? null : $peak - $start;
    }

    private static function difference(MemorySnapshot $from, MemorySnapshot $to, MemoryMetric $metric): ?int
    {
        $start = $from->bytes($metric);
        $end = $to->bytes($metric);

        return $start === null || $end === null ? null : $end - $start;
    }
}
