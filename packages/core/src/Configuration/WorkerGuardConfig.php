<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Configuration;

use PHPWorkerGuard\DTO\MemoryMetric;
use PHPWorkerGuard\Exceptions\InvalidConfiguration;
use PHPWorkerGuard\Memory\Metrics\MemoryStatistics;

/**
 * Settings of one worker guard. They cannot change after creation.
 */
final readonly class WorkerGuardConfig
{
    /**
     * @param bool         $enabled                Turns everything off when false, including the resetters.
     * @param bool         $monitoringEnabled      Whether to measure memory.
     * @param int          $sampleSize             How many requests the memory history keeps and the analyzer sees.
     * @param bool         $resettersEnabled       Whether to run the registered resetters.
     * @param bool         $stopOnResetterFailure  Whether to skip the remaining resetters after one fails.
     * @param bool         $collectGarbage         Whether to collect reference cycles after every request.
     * @param MemoryMetric $memoryMetric           The metric to analyze.
     * @param int          $warningThresholdBytes  Memory one request may need before it causes a warning.
     * @param int          $criticalThresholdBytes Memory one request may need, or a worker may gain, before it is
     *                                             critical.
     * @param int          $growthThresholdBytes   Sustained growth, in recent requests or over the worker's
     *                                             life, that causes a warning.
     * @param int          $consecutiveSamples     How many positive deltas in a row are reported as a pattern.
     *
     * @throws InvalidConfiguration When a number is out of range or two options contradict each other.
     */
    public function __construct(
        public bool $enabled = true,
        public bool $monitoringEnabled = true,
        public int $sampleSize = 50,
        public bool $resettersEnabled = true,
        public bool $stopOnResetterFailure = false,
        public bool $collectGarbage = false,
        public MemoryMetric $memoryMetric = MemoryMetric::Used,
        public int $warningThresholdBytes = 10 * 1024 * 1024,
        public int $criticalThresholdBytes = 50 * 1024 * 1024,
        public int $growthThresholdBytes = 30 * 1024 * 1024,
        public int $consecutiveSamples = 5,
    ) {
        $minimums = [
            'sample_size' => [MemoryStatistics::MINIMUM_TREND_SAMPLES, $sampleSize],
            'warning_threshold' => [1, $warningThresholdBytes],
            'critical_threshold' => [1, $criticalThresholdBytes],
            'growth_threshold' => [1, $growthThresholdBytes],
            'consecutive_samples' => [2, $consecutiveSamples],
        ];

        foreach ($minimums as $option => [$minimum, $value]) {
            if ($value < $minimum) {
                throw InvalidConfiguration::belowMinimum('monitoring.' . $option, $minimum, $value);
            }
        }

        if ($warningThresholdBytes > $criticalThresholdBytes) {
            throw InvalidConfiguration::exceeds('monitoring.warning_threshold', 'monitoring.critical_threshold');
        }

        if ($consecutiveSamples > $sampleSize) {
            throw InvalidConfiguration::exceeds('monitoring.consecutive_samples', 'monitoring.sample_size');
        }
    }

    /**
     * Creates the settings from a configuration array. Options that are left out keep their default.
     *
     * @param array<array-key, mixed> $options
     *
     * @throws InvalidConfiguration When an option is unknown or has an unusable value.
     */
    public static function fromArray(array $options): self
    {
        $defaults = new self();
        self::rejectUnknown($options, ['enabled', 'monitoring', 'resetters', 'garbage_collection']);
        $monitoring = self::section($options, 'monitoring', [
            'enabled',
            'memory_metric',
            'sample_size',
            'warning_threshold',
            'critical_threshold',
            'growth_threshold',
            'consecutive_samples',
        ]);
        $resetters = self::section($options, 'resetters', ['enabled', 'stop_on_failure']);
        $garbage = self::section($options, 'garbage_collection', ['enabled']);

        return new self(
            self::bool($options, 'enabled', $defaults->enabled),
            self::bool($monitoring, 'enabled', $defaults->monitoringEnabled, 'monitoring.'),
            self::int($monitoring, 'sample_size', $defaults->sampleSize, 'monitoring.'),
            self::bool($resetters, 'enabled', $defaults->resettersEnabled, 'resetters.'),
            self::bool($resetters, 'stop_on_failure', $defaults->stopOnResetterFailure, 'resetters.'),
            self::bool($garbage, 'enabled', $defaults->collectGarbage, 'garbage_collection.'),
            self::metric($monitoring, $defaults->memoryMetric),
            self::int($monitoring, 'warning_threshold', $defaults->warningThresholdBytes, 'monitoring.'),
            self::int($monitoring, 'critical_threshold', $defaults->criticalThresholdBytes, 'monitoring.'),
            self::int($monitoring, 'growth_threshold', $defaults->growthThresholdBytes, 'monitoring.'),
            self::int($monitoring, 'consecutive_samples', $defaults->consecutiveSamples, 'monitoring.'),
        );
    }

    /**
     * @param array<array-key, mixed> $options
     * @param list<string>            $known
     *
     * @return array<array-key, mixed>
     */
    private static function section(array $options, string $name, array $known): array
    {
        $section = array_key_exists($name, $options) ? $options[$name] : [];

        if (!is_array($section)) {
            throw InvalidConfiguration::wrongType($name, 'array', $section);
        }

        self::rejectUnknown($section, $known, $name . '.');

        return $section;
    }

    /**
     * @param array<array-key, mixed> $options
     * @param list<string>            $known
     */
    private static function rejectUnknown(array $options, array $known, string $prefix = ''): void
    {
        foreach (array_keys($options) as $option) {
            if (!in_array($option, $known, true)) {
                throw InvalidConfiguration::unknownOption($prefix . $option);
            }
        }
    }

    /**
     * @param array<array-key, mixed> $options
     */
    private static function bool(array $options, string $name, bool $default, string $prefix = ''): bool
    {
        $value = array_key_exists($name, $options) ? $options[$name] : $default;

        return is_bool($value) ? $value : throw InvalidConfiguration::wrongType($prefix . $name, 'bool', $value);
    }

    /**
     * @param array<array-key, mixed> $monitoring
     */
    private static function metric(array $monitoring, MemoryMetric $default): MemoryMetric
    {
        $name = 'monitoring.memory_metric';
        $value = array_key_exists('memory_metric', $monitoring) ? $monitoring['memory_metric'] : $default->value;

        if (!is_string($value)) {
            throw InvalidConfiguration::wrongType($name, 'string', $value);
        }

        return MemoryMetric::tryFrom($value)
            ?? throw InvalidConfiguration::notAccepted($name, array_column(MemoryMetric::cases(), 'value'), $value);
    }

    /**
     * @param array<array-key, mixed> $options
     */
    private static function int(array $options, string $name, int $default, string $prefix): int
    {
        $value = array_key_exists($name, $options) ? $options[$name] : $default;

        return is_int($value) ? $value : throw InvalidConfiguration::wrongType($prefix . $name, 'int', $value);
    }
}
