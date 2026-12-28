<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Unit\Memory;

use PHPUnit\Framework\TestCase;
use PHPWorkerGuard\DTO\MemoryMetric;
use PHPWorkerGuard\DTO\MemorySample;
use PHPWorkerGuard\Memory\Providers\LinuxRssReader;
use PHPWorkerGuard\Memory\Providers\PhpMemoryProvider;
use PHPWorkerGuard\Memory\Providers\PhpPeakMemoryResetter;

/**
 * Uses PHP's real memory counters. Allocations are large and bounds are loose, so unrelated
 * allocations cannot change the outcome.
 */
final class PhpMemoryProviderTest extends TestCase
{
    private const MIB = 1024 * 1024;

    public function testSeesMemoryThatIsHeldAndThenReleased(): void
    {
        $provider = new PhpMemoryProvider();

        $before = $provider->snapshot();
        $held = str_repeat('x', 16 * self::MIB);
        $during = $provider->snapshot();
        self::assertSame(16 * self::MIB, strlen($held));
        unset($held);
        $after = $provider->snapshot();

        self::assertEqualsWithDelta(16 * self::MIB, $during->usedBytes - $before->usedBytes, self::MIB);
        self::assertEqualsWithDelta(0, $after->usedBytes - $before->usedBytes, self::MIB);
        self::assertGreaterThanOrEqual($during->usedBytes, $during->allocatedBytes);
    }

    public function testPeakBelongsToOneRequestAfterAReset(): void
    {
        $provider = new PhpMemoryProvider();
        $peak = new PhpPeakMemoryResetter();

        $large = $this->measureRequest($provider, $peak, 1, 32 * self::MIB);
        $small = $this->measureRequest($provider, $peak, 2, 4 * self::MIB);

        self::assertEqualsWithDelta(
            32 * self::MIB,
            $large->applicationPeakIncrease(MemoryMetric::Used),
            self::MIB,
        );
        self::assertEqualsWithDelta(
            4 * self::MIB,
            $small->applicationPeakIncrease(MemoryMetric::Used),
            self::MIB,
        );
        self::assertLessThan(
            $large->afterApplication->peakAllocatedBytes,
            $small->afterApplication->peakAllocatedBytes,
        );
    }

    public function testSnapshotDoesNotResetThePeak(): void
    {
        $provider = new PhpMemoryProvider();
        (new PhpPeakMemoryResetter())->resetPeak();
        $temporary = str_repeat('x', 8 * self::MIB);
        unset($temporary);

        $first = $provider->snapshot();
        $second = $provider->snapshot();

        self::assertGreaterThan($first->usedBytes + 7 * self::MIB, $first->peakUsedBytes);
        self::assertSame($first->peakUsedBytes, $second->peakUsedBytes);
    }

    public function testRssIsOnlyReadWhenAskedFor(): void
    {
        $file = __DIR__ . '/../../Fixtures/proc-status.txt';

        self::assertNull((new PhpMemoryProvider())->snapshot()->processRssBytes);
        self::assertSame(
            21504 * 1024,
            (new PhpMemoryProvider(new LinuxRssReader($file)))->snapshot()->processRssBytes,
        );
    }

    private function measureRequest(
        PhpMemoryProvider $provider,
        PhpPeakMemoryResetter $peak,
        int $number,
        int $bytes,
    ): MemorySample {
        $peak->resetPeak();
        $before = $provider->snapshot();
        $temporary = str_repeat('x', $bytes);
        unset($temporary);
        $after = $provider->snapshot();

        return new MemorySample($number, $before, $after, $after);
    }
}
