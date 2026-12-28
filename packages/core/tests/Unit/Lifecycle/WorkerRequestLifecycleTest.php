<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Unit\Lifecycle;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPWorkerGuard\Configuration\WorkerGuardConfig;
use PHPWorkerGuard\Contracts\Clock;
use PHPWorkerGuard\Contracts\StateResetter;
use PHPWorkerGuard\Contracts\StateResetterRegistry;
use PHPWorkerGuard\DTO\GuardFailure;
use PHPWorkerGuard\DTO\LifecycleState;
use PHPWorkerGuard\DTO\MemoryAnalysis;
use PHPWorkerGuard\DTO\MemoryMetric;
use PHPWorkerGuard\DTO\MemoryPattern;
use PHPWorkerGuard\DTO\MemorySample;
use PHPWorkerGuard\DTO\RequestMemoryReport;
use PHPWorkerGuard\DTO\ResetContext;
use PHPWorkerGuard\DTO\ResetReport;
use PHPWorkerGuard\DTO\Severity;
use PHPWorkerGuard\Events\GuardEvent;
use PHPWorkerGuard\Events\MemoryCritical;
use PHPWorkerGuard\Events\MemoryWarning;
use PHPWorkerGuard\Events\RequestCompleted;
use PHPWorkerGuard\Events\RequestMeasured;
use PHPWorkerGuard\Events\RequestStarted;
use PHPWorkerGuard\Events\ResetterExecuted;
use PHPWorkerGuard\Events\ResetterFailed;
use PHPWorkerGuard\Exceptions\InvalidLifecycleTransition;
use PHPWorkerGuard\Lifecycle\WorkerContext;
use PHPWorkerGuard\Lifecycle\WorkerRequestLifecycle;
use PHPWorkerGuard\Memory\Monitoring\MemoryCollector;
use PHPWorkerGuard\Memory\Monitoring\MemoryHistory;
use PHPWorkerGuard\Tests\Fixtures\CallbackAnalyzer;
use PHPWorkerGuard\Tests\Fixtures\CallbackReporter;
use PHPWorkerGuard\Tests\Fixtures\CallbackResetter;
use PHPWorkerGuard\Tests\Fixtures\CallbackSubscriber;
use PHPWorkerGuard\Tests\Fixtures\FakeMemory;
use PHPWorkerGuard\Tests\Fixtures\ManualClock;
use PHPWorkerGuard\WorkerGuard;
use RuntimeException;
use stdClass;
use WeakReference;

final class WorkerRequestLifecycleTest extends TestCase
{
    private FakeMemory $memory;

    private ManualClock $clock;

    private ?RequestMemoryReport $lastReport = null;

    protected function setUp(): void
    {
        $this->memory = new FakeMemory();
        $this->clock = new ManualClock();
    }

    public function testReportsMemoryDurationAndResetters(): void
    {
        $guard = $this->guard();
        $guard->resetters()->register('cache', new CallbackResetter(function (): void {
            $this->memory->allocate(-60);
            $this->clock->advance(9);
        }));

        $guard->lifecycle()->beginRequest();
        $this->memory->allocate(500);
        $this->memory->allocate(-400);
        $this->clock->advance(70);
        $report = $guard->lifecycle()->endRequest();

        self::assertSame('worker-1', $report->workerId);
        self::assertSame(1, $report->requestNumber);
        self::assertSame(70, $report->durationNanoseconds);
        self::assertSame(100, $report->sample?->applicationDelta(MemoryMetric::Used));
        self::assertSame(40, $report->sample->retainedDelta(MemoryMetric::Used));
        self::assertSame(500, $report->sample->applicationPeakIncrease(MemoryMetric::Used));
        self::assertSame(9, $report->resets->durationNanoseconds());
        self::assertFalse($report->applicationFailed());
        self::assertSame(Severity::Healthy, $report->analysis?->severity);
        self::assertSame([], $report->guardFailures);
        self::assertSame(LifecycleState::Idle, $guard->lifecycle()->state());
    }

    public function testBeginningTwiceIsRefusedAndKeepsTheActiveRequest(): void
    {
        $guard = $this->guard();
        $guard->lifecycle()->beginRequest();
        $this->memory->allocate(10);

        try {
            $guard->lifecycle()->beginRequest();
            self::fail('A second request must be refused.');
        } catch (InvalidLifecycleTransition) {
        }

        $report = $guard->lifecycle()->endRequest();

        self::assertSame(1, $report->requestNumber);
        self::assertSame(10, $report->sample?->retainedDelta(MemoryMetric::Used));
    }

    public function testEndingWithoutBeginningIsRefusedAndRunsNoResetter(): void
    {
        $guard = $this->guard();
        $guard->resetters()->register('cache', new CallbackResetter(static fn () => self::fail('Must not run.')));

        $this->expectException(InvalidLifecycleTransition::class);

        $guard->lifecycle()->endRequest();
    }

    public function testEndingTwiceDoesNotCleanUpTwice(): void
    {
        $runs = 0;
        $guard = $this->guard();
        $guard->resetters()->register('cache', new CallbackResetter(static function () use (&$runs): void {
            $runs++;
        }));
        $guard->lifecycle()->beginRequest();
        $guard->lifecycle()->endRequest();

        try {
            $guard->lifecycle()->endRequest();
            self::fail('A second end must be refused.');
        } catch (InvalidLifecycleTransition) {
        }

        self::assertSame(1, $runs);
    }

    public function testApplicationExceptionSurvivesFailingCleanup(): void
    {
        $guard = $this->guard(reporters: [
            new CallbackReporter(static fn () => throw new RuntimeException('reporter')),
        ]);
        $guard->resetters()->register(
            'broken',
            new CallbackResetter(static fn () => throw new RuntimeException('cleanup')),
        );
        $original = new RuntimeException('application');
        $caught = null;

        try {
            $this->serveFailingRequest($guard, $original);
        } catch (RuntimeException $caught) {
        }

        $report = $this->lastReport;
        self::assertSame($original, $caught);
        self::assertNull($original->getPrevious());
        self::assertNotNull($report);
        self::assertTrue($report->resets->hasFailures());
        self::assertSame(['reporter'], self::components($report));
        self::assertSame(LifecycleState::Idle, $guard->lifecycle()->state());
    }

    public function testTellsResettersAndReportWhenTheApplicationFailed(): void
    {
        $seen = [];
        $guard = $this->guard();
        $guard->resetters()->register('a', new CallbackResetter(
            static function (ResetContext $context) use (&$seen): void {
                $seen[] = [$context->workerId, $context->requestNumber, $context->applicationFailed];
            },
        ));

        $guard->lifecycle()->beginRequest();
        $guard->lifecycle()->endRequest();
        $guard->lifecycle()->beginRequest();
        $report = $guard->lifecycle()->endRequest(new RuntimeException('secret'));

        self::assertSame([['worker-1', 1, false], ['worker-1', 2, true]], $seen);
        self::assertSame(RuntimeException::class, $report->applicationExceptionClass);
    }

    public function testDoesNotRetainTheApplicationException(): void
    {
        $guard = $this->guard();
        $payload = new stdClass();
        $reference = WeakReference::create($payload);
        $exception = new class ($payload) extends RuntimeException {
            public function __construct(public readonly stdClass $payload)
            {
                parent::__construct('failed');
            }
        };

        $guard->lifecycle()->beginRequest();
        $report = $guard->lifecycle()->endRequest($exception);
        unset($exception, $payload);

        self::assertNull($reference->get());
        self::assertSame('RuntimeException@anonymous', $report->applicationExceptionClass);
    }

    public function testSendsEventsInOrder(): void
    {
        $events = [];
        $guard = $this->guard(
            subscribers: [new CallbackSubscriber(static function (GuardEvent $event) use (&$events): void {
                $events[] = $event::class;
            })],
        );
        $guard->resetters()->register('good', new CallbackResetter(static function (): void {
        }));
        $guard->resetters()->register('bad', new CallbackResetter(static fn () => throw new RuntimeException()));

        $guard->lifecycle()->beginRequest();
        self::assertSame([RequestStarted::class], $events);
        $guard->lifecycle()->endRequest();

        self::assertSame([
            RequestStarted::class,
            ResetterExecuted::class,
            ResetterFailed::class,
            RequestMeasured::class,
            RequestCompleted::class,
        ], $events);
    }

    /**
     * @param class-string|null $expected
     */
    #[DataProvider('severities')]
    public function testSendsAMemoryEventOnlyForWarningAndCritical(Severity $severity, ?string $expected): void
    {
        $events = [];
        $guard = $this->guard(
            analyzer: new CallbackAnalyzer(static fn (): MemoryAnalysis => new MemoryAnalysis(
                $severity,
                MemoryMetric::Used,
                1,
                0,
                [MemoryPattern::SustainedGrowth],
            )),
            subscribers: [new CallbackSubscriber(static function (GuardEvent $event) use (&$events): void {
                if ($event instanceof MemoryWarning || $event instanceof MemoryCritical) {
                    $events[] = $event::class;
                }
            })],
        );

        $guard->lifecycle()->beginRequest();
        $report = $guard->lifecycle()->endRequest();

        self::assertSame($expected === null ? [] : [$expected], $events);
        self::assertSame($severity, $report->analysis?->severity);
    }

    /**
     * @return iterable<string, array{Severity, class-string|null}>
     */
    public static function severities(): iterable
    {
        yield 'healthy' => [Severity::Healthy, null];
        yield 'warning' => [Severity::Warning, MemoryWarning::class];
        yield 'critical' => [Severity::Critical, MemoryCritical::class];
    }

    public function testCountsProblemsPerWorker(): void
    {
        $guard = $this->guard(new WorkerGuardConfig(warningThresholdBytes: 100, criticalThresholdBytes: 200));
        $guard->resetters()->register('fails when critical', new CallbackResetter(function (): void {
            if ($this->memory->peak - $this->memory->used >= 200) {
                throw new RuntimeException();
            }
        }));

        foreach ([10, 100, 150, 200] as $bytes) {
            $guard->lifecycle()->beginRequest();
            $this->memory->allocate($bytes);
            $this->memory->allocate(-$bytes);
            $guard->lifecycle()->endRequest();
        }

        $statistics = $guard->context()->statistics;
        self::assertSame(2, $statistics->warnings());
        self::assertSame(1, $statistics->criticals());
        self::assertSame(1, $statistics->failedCleanups());
        self::assertSame(0, $statistics->guardFailures());
        self::assertSame(0, $this->guard()->context()->statistics->warnings());
    }

    public function testAnalyzerSeesBoundedHistoryMeasuredAfterCleanup(): void
    {
        $windows = [];
        $guard = $this->guard(
            new WorkerGuardConfig(sampleSize: 8),
            new CallbackAnalyzer(static function (array $samples) use (&$windows): MemoryAnalysis {
                $windows[] = array_map(static fn (MemorySample $sample): array => [
                    $sample->requestNumber,
                    $sample->retainedDelta(MemoryMetric::Used),
                ], $samples);

                return new MemoryAnalysis(Severity::Healthy, MemoryMetric::Used, count($samples), 0);
            }),
        );
        $guard->resetters()->register('cache', new CallbackResetter(fn () => $this->memory->allocate(-100)));

        foreach (range(1, 10) as $ignored) {
            $guard->lifecycle()->beginRequest();
            $this->memory->allocate(100);
            $guard->lifecycle()->endRequest();
        }

        self::assertSame([[1, 0]], $windows[0]);
        self::assertSame([[1, 0], [2, 0]], $windows[1]);
        self::assertSame([3, 4, 5, 6, 7, 8, 9, 10], array_column($windows[9], 0));
        self::assertSame([0], array_values(array_unique(array_column($windows[9], 1))));
    }

    #[DataProvider('failingReadings')]
    public function testMemoryFailureIsReportedAndResettersStillRun(int $reading): void
    {
        $runs = 0;
        $guard = $this->guard();
        $guard->resetters()->register('cache', new CallbackResetter(static function () use (&$runs): void {
            $runs++;
        }));
        $this->memory->failAtReading = $reading;

        $guard->lifecycle()->beginRequest();
        $report = $guard->lifecycle()->endRequest();
        $guard->lifecycle()->beginRequest();
        $next = $guard->lifecycle()->endRequest();

        self::assertNull($report->sample);
        self::assertSame(['memory'], self::components($report));
        self::assertSame('Memory cannot be read.', $report->guardFailures[0]->failureMessage);
        self::assertNotNull($next->sample);
        self::assertSame([], $next->guardFailures);
        self::assertSame(2, $runs);
        self::assertCount(1, $guard->context()->history);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function failingReadings(): iterable
    {
        yield 'before' => [1];
        yield 'after application' => [2];
        yield 'after cleanup' => [3];
    }

    public function testAnalyzerSubscriberAndReporterFailuresAreAllReported(): void
    {
        $reported = [];
        $guard = $this->guard(
            analyzer: new CallbackAnalyzer(static fn () => throw new RuntimeException()),
            subscribers: [
                new CallbackSubscriber(static function (GuardEvent $event): void {
                    if ($event instanceof RequestStarted || $event instanceof RequestCompleted) {
                        throw new RuntimeException();
                    }
                }),
            ],
            reporters: [
                new CallbackReporter(static fn () => throw new RuntimeException()),
                new CallbackReporter(static function (RequestMemoryReport $report) use (&$reported): void {
                    $reported[] = $report->requestNumber;
                }),
            ],
        );

        $guard->lifecycle()->beginRequest();
        $report = $guard->lifecycle()->endRequest();

        self::assertSame(['subscriber', 'analyzer', 'subscriber', 'reporter'], self::components($report));
        self::assertSame(4, $guard->context()->statistics->guardFailures());
        self::assertSame([1], $reported);
    }

    public function testFailingClockGivesAZeroDuration(): void
    {
        $clock = new class () implements Clock {
            public function nanoseconds(): int
            {
                throw new RuntimeException();
            }
        };
        $guard = WorkerGuard::create(workerId: 'worker-1', memory: $this->memory, peak: $this->memory, clock: $clock);

        $guard->lifecycle()->beginRequest();
        $report = $guard->lifecycle()->endRequest();

        self::assertSame(0, $report->durationNanoseconds);
        self::assertSame(['clock', 'clock'], self::components($report));
    }

    public function testCustomRegistryThatThrowsIsReported(): void
    {
        $registry = new class () implements StateResetterRegistry {
            public function register(string $name, StateResetter $resetter, int $priority = 0): void
            {
            }

            public function unregister(string $name): bool
            {
                return false;
            }

            public function has(string $name): bool
            {
                return false;
            }

            public function names(): array
            {
                return [];
            }

            public function resetAll(ResetContext $context): ResetReport
            {
                throw new RuntimeException();
            }
        };
        $context = new WorkerContext('worker-1', new WorkerGuardConfig(), $registry, new MemoryHistory(1));
        $lifecycle = new WorkerRequestLifecycle(
            $context,
            new MemoryCollector($this->memory, $this->memory),
            $this->clock,
        );

        $lifecycle->beginRequest();
        $report = $lifecycle->endRequest();

        self::assertSame(['resetters'], self::components($report));
        self::assertSame(LifecycleState::Idle, $lifecycle->state());
    }

    public function testResetterCannotRestartOrEndTheLifecycle(): void
    {
        $guard = $this->guard();
        $guard->resetters()->register('begin', new CallbackResetter(
            static fn () => $guard->lifecycle()->beginRequest(),
        ));
        $guard->resetters()->register('end', new CallbackResetter(static function () use ($guard): void {
            $guard->lifecycle()->endRequest();
        }));

        $guard->lifecycle()->beginRequest();
        $report = $guard->lifecycle()->endRequest();

        self::assertCount(2, $report->resets->failures());
        self::assertSame(InvalidLifecycleTransition::class, $report->resets->results[0]->failureClass);
        self::assertSame(1, $guard->context()->requestCount());
        self::assertSame(LifecycleState::Idle, $guard->lifecycle()->state());
    }

    public function testMonitoringCanBeTurnedOffWithoutTurningOffResetters(): void
    {
        $guard = $this->guard(new WorkerGuardConfig(monitoringEnabled: false));
        $guard->resetters()->register('cache', new CallbackResetter(static function (): void {
        }));

        $guard->lifecycle()->beginRequest();
        $report = $guard->lifecycle()->endRequest();

        self::assertNull($report->sample);
        self::assertSame(0, $this->memory->readings);
        self::assertCount(1, $report->resets->results);
    }

    public function testResettersCanBeTurnedOffWithoutTurningOffMonitoring(): void
    {
        $guard = $this->guard(new WorkerGuardConfig(resettersEnabled: false));
        $guard->resetters()->register('cache', new CallbackResetter(static fn () => self::fail('Must not run.')));

        $guard->lifecycle()->beginRequest();
        $report = $guard->lifecycle()->endRequest();

        self::assertNotNull($report->sample);
        self::assertSame([], $report->resets->results);
    }

    public function testDisabledGuardOnlyTracksTheLifecycle(): void
    {
        $guard = $this->guard(
            new WorkerGuardConfig(enabled: false),
            subscribers: [new CallbackSubscriber(static fn () => self::fail('Must not be called.'))],
            reporters: [new CallbackReporter(static fn () => self::fail('Must not be called.'))],
        );
        $guard->resetters()->register('cache', new CallbackResetter(static fn () => self::fail('Must not run.')));

        $guard->lifecycle()->beginRequest();
        $report = $guard->lifecycle()->endRequest();

        self::assertNull($report->sample);
        self::assertSame([], $report->resets->results);
        self::assertSame([], $report->guardFailures);
        self::assertSame(0, $this->memory->readings);
        self::assertSame(1, $report->requestNumber);
    }

    #[DataProvider('garbageCollection')]
    public function testCollectsCyclesOnlyWhenAsked(bool $collect): void
    {
        gc_collect_cycles();
        $guard = $this->guard(new WorkerGuardConfig(collectGarbage: $collect));
        $guard->lifecycle()->beginRequest();
        $cycle = new stdClass();
        $cycle->self = $cycle;
        $reference = WeakReference::create($cycle);
        unset($cycle);

        $guard->lifecycle()->endRequest();

        self::assertSame($collect, $reference->get() === null);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function garbageCollection(): iterable
    {
        yield 'on' => [true];
        yield 'off' => [false];
    }

    private function serveFailingRequest(WorkerGuard $guard, RuntimeException $failure): void
    {
        $guard->lifecycle()->beginRequest();

        try {
            throw $failure;
        } finally {
            $this->lastReport = $guard->lifecycle()->endRequest();
        }
    }

    /**
     * @param list<CallbackSubscriber> $subscribers
     * @param list<CallbackReporter>   $reporters
     */
    private function guard(
        WorkerGuardConfig $config = new WorkerGuardConfig(),
        ?CallbackAnalyzer $analyzer = null,
        array $subscribers = [],
        array $reporters = [],
    ): WorkerGuard {
        return WorkerGuard::create(
            $config,
            'worker-1',
            $analyzer,
            $subscribers,
            $reporters,
            $this->memory,
            $this->memory,
            $this->clock,
        );
    }

    /**
     * @return list<string>
     */
    private static function components(RequestMemoryReport $report): array
    {
        return array_map(static fn (GuardFailure $failure): string => $failure->component, $report->guardFailures);
    }
}
