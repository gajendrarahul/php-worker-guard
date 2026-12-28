<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Unit\Configuration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPWorkerGuard\Configuration\WorkerGuardConfig;
use PHPWorkerGuard\DTO\MemoryMetric;
use PHPWorkerGuard\Exceptions\InvalidConfiguration;

final class WorkerGuardConfigTest extends TestCase
{
    public function testEmptyArrayGivesTheDefaults(): void
    {
        $config = WorkerGuardConfig::fromArray([]);

        self::assertEquals(new WorkerGuardConfig(), $config);
        self::assertTrue($config->enabled);
        self::assertTrue($config->monitoringEnabled);
        self::assertSame(50, $config->sampleSize);
        self::assertTrue($config->resettersEnabled);
        self::assertFalse($config->stopOnResetterFailure);
        self::assertFalse($config->collectGarbage);
        self::assertSame(MemoryMetric::Used, $config->memoryMetric);
        self::assertSame(10_485_760, $config->warningThresholdBytes);
        self::assertSame(52_428_800, $config->criticalThresholdBytes);
        self::assertSame(31_457_280, $config->growthThresholdBytes);
        self::assertSame(5, $config->consecutiveSamples);
    }

    public function testReadsEveryOption(): void
    {
        self::assertEquals(
            new WorkerGuardConfig(
                enabled: false,
                monitoringEnabled: false,
                sampleSize: 9,
                resettersEnabled: false,
                stopOnResetterFailure: true,
                collectGarbage: true,
                memoryMetric: MemoryMetric::Allocated,
                warningThresholdBytes: 1,
                criticalThresholdBytes: 2,
                growthThresholdBytes: 3,
                consecutiveSamples: 4,
            ),
            WorkerGuardConfig::fromArray([
                'enabled' => false,
                'monitoring' => [
                    'enabled' => false,
                    'memory_metric' => 'allocated',
                    'sample_size' => 9,
                    'warning_threshold' => 1,
                    'critical_threshold' => 2,
                    'growth_threshold' => 3,
                    'consecutive_samples' => 4,
                ],
                'resetters' => ['enabled' => false, 'stop_on_failure' => true],
                'garbage_collection' => ['enabled' => true],
            ]),
        );
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[DataProvider('invalidOptions')]
    public function testRejectsInvalidOptions(array $options, string $message): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessage($message);

        WorkerGuardConfig::fromArray($options);
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, string}>
     */
    public static function invalidOptions(): iterable
    {
        yield 'unknown option' => [['enabeld' => true], 'Unknown configuration option "enabeld".'];
        yield 'unknown nested option' => [
            ['monitoring' => ['samples' => 5]],
            'Unknown configuration option "monitoring.samples".',
        ];
        yield 'list instead of options' => [[true], 'Unknown configuration option "0".'];
        yield 'section is not an array' => [
            ['resetters' => true],
            'Configuration option "resetters" must be of type array, bool given.',
        ];
        yield 'null is not a default' => [
            ['enabled' => null],
            'Configuration option "enabled" must be of type bool, null given.',
        ];
        yield 'text from an environment variable' => [
            ['monitoring' => ['sample_size' => '50']],
            'Configuration option "monitoring.sample_size" must be of type int, string given.',
        ];
        yield 'history too short to show a trend' => [
            ['monitoring' => ['sample_size' => 7]],
            'Configuration option "monitoring.sample_size" must be at least 8, got 7.',
        ];
        yield 'zero threshold' => [
            ['monitoring' => ['growth_threshold' => 0]],
            'Configuration option "monitoring.growth_threshold" must be at least 1, got 0.',
        ];
        yield 'one sample is not a series' => [
            ['monitoring' => ['consecutive_samples' => 1]],
            'Configuration option "monitoring.consecutive_samples" must be at least 2, got 1.',
        ];
        yield 'warning above critical' => [
            ['monitoring' => ['warning_threshold' => 3, 'critical_threshold' => 2]],
            '"monitoring.warning_threshold" must not be greater than "monitoring.critical_threshold".',
        ];
        yield 'series longer than the history' => [
            ['monitoring' => ['sample_size' => 8, 'consecutive_samples' => 9]],
            '"monitoring.consecutive_samples" must not be greater than "monitoring.sample_size".',
        ];
        yield 'unknown metric' => [
            ['monitoring' => ['memory_metric' => 'heap']],
            'Configuration option "monitoring.memory_metric" must be one of used, allocated, rss, got "heap".',
        ];
        yield 'metric of the wrong type' => [
            ['monitoring' => ['memory_metric' => 5]],
            'Configuration option "monitoring.memory_metric" must be of type string, int given.',
        ];
    }
}
