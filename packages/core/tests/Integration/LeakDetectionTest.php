<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Integration;

use ArrayObject;
use Closure;
use PHPUnit\Framework\TestCase;
use PHPWorkerGuard\Configuration\WorkerGuardConfig;
use PHPWorkerGuard\DTO\MemoryPattern;
use PHPWorkerGuard\DTO\RequestMemoryReport;
use PHPWorkerGuard\DTO\Severity;
use PHPWorkerGuard\Tests\Fixtures\CallbackResetter;
use PHPWorkerGuard\Tests\Fixtures\FakeMemory;
use PHPWorkerGuard\WorkerGuard;
use stdClass;

/**
 * Runs workers that really hold on to memory, measured with PHP's own counters.
 */
final class LeakDetectionTest extends TestCase
{
    private const KIB = 1024;

    /** @var ArrayObject<int, string> */
    private ArrayObject $cache;

    protected function setUp(): void
    {
        $this->cache = new ArrayObject();
    }

    public function testDetectsAServiceThatKeepsEveryResponse(): void
    {
        $report = $this->serve(self::guard(), function (): void {
            $this->remember(64);
        });

        self::assertSame(Severity::Warning, $report->analysis?->severity);
        self::assertContains(MemoryPattern::SustainedGrowth, $report->analysis->patterns);
    }

    public function testDetectsALeakTooSlowForTheRecentRequests(): void
    {
        // About 240 KiB within the 20 remembered requests, and the limit is 512 KiB.
        $leak = function (): void {
            $this->remember(16);
        };

        self::assertSame(Severity::Healthy, $this->serve(self::guard(), $leak, 25)->analysis?->severity);

        $analysis = $this->serve(self::guard(), $leak, 150)->analysis;

        self::assertSame(Severity::Warning, $analysis?->severity);
        self::assertContains(MemoryPattern::SustainedGrowth, $analysis->patterns);
        self::assertGreaterThan(100, $analysis->growthRequests);
    }

    public function testStaysHealthyWhenAResetterClearsTheService(): void
    {
        $guard = self::guard();
        $guard->resetters()->register('cache', new CallbackResetter(function (): void {
            $this->cache->exchangeArray([]);
        }));

        $report = $this->serve($guard, function (): void {
            $this->remember(64);
        });

        self::assertSame(Severity::Healthy, $report->analysis?->severity);
        self::assertSame(0, $guard->context()->statistics->warnings());
    }

    public function testDoesNotMistakeUncollectedCyclesForALeak(): void
    {
        $guard = self::guard();

        $this->serve($guard, static function (): void {
            self::createGarbage(64);
        }, 300);

        self::assertSame(0, $guard->context()->statistics->warnings());
        self::assertSame(0, $guard->context()->statistics->criticals());
    }

    public function testGarbageFromStartingTheWorkerDoesNotHideALeak(): void
    {
        self::createGarbage(4096);

        $report = $this->serve(self::guard(), function (): void {
            $this->remember(64);
        }, 22);

        self::assertSame(Severity::Warning, $report->analysis?->severity);
    }

    public function testAWorkerThatLeaksDoesNotCollectGarbageAfterEveryRequest(): void
    {
        $memory = new FakeMemory();
        $guard = WorkerGuard::create(
            new WorkerGuardConfig(sampleSize: 20, growthThresholdBytes: 10_000),
            memory: $memory,
            peak: $memory,
        );

        $this->serve($guard, static fn () => $memory->allocate(1_000), 100);
        $extraReadings = $memory->readings - 3 * 100;

        self::assertGreaterThan(50, $guard->context()->statistics->warnings());
        self::assertGreaterThan(0, $extraReadings);
        self::assertLessThanOrEqual(10, $extraReadings);
    }

    public function testDoesNotMistakeAWarmCacheForALeak(): void
    {
        $guard = self::guard();

        $this->serve($guard, function (): void {
            if (count($this->cache) === 0) {
                $this->remember(900);
            }
        });

        self::assertSame(0, $guard->context()->statistics->warnings());
        self::assertSame(0, $guard->context()->statistics->criticals());
    }

    private static function createGarbage(int $kibibytes): void
    {
        $cycle = new stdClass();
        $cycle->self = $cycle;
        $cycle->data = str_repeat('x', $kibibytes * self::KIB);
    }

    private function remember(int $kibibytes): void
    {
        $this->cache->append(str_repeat('x', $kibibytes * self::KIB));
    }

    /**
     * @param Closure(): mixed $application
     */
    private function serve(WorkerGuard $guard, Closure $application, int $requests = 40): RequestMemoryReport
    {
        $guard->lifecycle()->beginRequest();
        $application();
        $report = $guard->lifecycle()->endRequest();

        for ($request = 2; $request <= $requests; $request++) {
            $guard->lifecycle()->beginRequest();
            $application();
            $report = $guard->lifecycle()->endRequest();
        }

        return $report;
    }

    private static function guard(): WorkerGuard
    {
        return WorkerGuard::create(new WorkerGuardConfig(
            sampleSize: 20,
            warningThresholdBytes: 1024 * self::KIB,
            criticalThresholdBytes: 8192 * self::KIB,
            growthThresholdBytes: 512 * self::KIB,
        ));
    }
}
