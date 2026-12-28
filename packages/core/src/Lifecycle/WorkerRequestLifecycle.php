<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Lifecycle;

use Closure;
use PHPWorkerGuard\Contracts\Clock;
use PHPWorkerGuard\Contracts\DiagnosticReporter;
use PHPWorkerGuard\Contracts\EventSubscriber;
use PHPWorkerGuard\Contracts\LongTermAnalyzer;
use PHPWorkerGuard\Contracts\MemoryAnalyzer;
use PHPWorkerGuard\Contracts\RequestLifecycle;
use PHPWorkerGuard\DTO\GuardFailure;
use PHPWorkerGuard\DTO\LifecycleState;
use PHPWorkerGuard\DTO\MemoryAnalysis;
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
use PHPWorkerGuard\Memory\Monitoring\MemoryCollector;
use Throwable;

/**
 * Runs the guard's work around each request of one worker.
 *
 * Exceptions from the memory provider, clock, analyzer, subscribers and reporters are recorded as
 * guard failures in the report. Only calling the methods in the wrong order throws.
 */
final class WorkerRequestLifecycle implements RequestLifecycle
{
    private ?int $startedAt = null;

    private ?int $garbageCollectedAt = null;

    /** @var list<GuardFailure> */
    private array $failures = [];

    /**
     * @param MemoryAnalyzer|null      $analyzer    Without one, reports contain no analysis.
     * @param list<EventSubscriber>    $subscribers
     * @param list<DiagnosticReporter> $reporters
     */
    public function __construct(
        private readonly WorkerContext $context,
        private readonly MemoryCollector $collector,
        private readonly Clock $clock,
        private readonly ?MemoryAnalyzer $analyzer = null,
        private readonly array $subscribers = [],
        private readonly array $reporters = [],
    ) {
    }

    /**
     * Starts a request: resets the memory peak and takes the first readings.
     *
     * @throws InvalidLifecycleTransition When a request is already active or being finalized.
     */
    public function beginRequest(): void
    {
        $this->context->transitionTo(LifecycleState::RequestActive);

        if (!$this->context->config->enabled) {
            return;
        }

        // Subscribers go first, so their memory and time are not counted as the application's.
        $this->dispatch(new RequestStarted($this->context->workerId, $this->context->requestCount()));

        if ($this->context->config->monitoringEnabled) {
            if ($this->context->requestCount() === 1) {
                // Garbage from starting the worker would hide growth until PHP frees it.
                $this->attempt('memory', gc_collect_cycles(...));
            }

            $this->attempt('memory', $this->collector->start(...));
        }

        $this->startedAt = $this->attempt('clock', $this->clock->nanoseconds(...));
    }

    /**
     * Finishes the request: measures, runs the resetters, measures again, then analyzes and reports.
     *
     * @throws InvalidLifecycleTransition When no request is active.
     */
    public function endRequest(?Throwable $exception = null): RequestMemoryReport
    {
        $this->context->transitionTo(LifecycleState::RequestFinalizing);

        try {
            $exceptionClass = $exception === null ? null : get_debug_type($exception);

            return $this->context->config->enabled
                ? $this->finalize($exceptionClass)
                : $this->report(null, 0, null, new ResetReport(), $exceptionClass);
        } finally {
            $this->startedAt = null;
            $this->failures = [];
            $this->collector->discard();
            $this->context->transitionTo(LifecycleState::Idle);
        }
    }

    /**
     * Returns the current state.
     */
    public function state(): LifecycleState
    {
        return $this->context->state();
    }

    private function finalize(?string $exceptionClass): RequestMemoryReport
    {
        $config = $this->context->config;
        $duration = $this->elapsed();

        if ($config->monitoringEnabled) {
            $this->attempt('memory', $this->collector->markApplicationFinished(...));
        }

        $resets = $this->runResetters($exceptionClass !== null);

        if ($config->collectGarbage) {
            gc_collect_cycles();
        }

        $sample = $config->monitoringEnabled
            ? $this->attempt('memory', fn (): ?MemorySample => $this->collector->finish($this->context->requestCount()))
            : null;

        // Events wait until here, so subscribers cannot disturb the readings.
        $analysis = null;

        if ($sample !== null) {
            $this->context->history->record($sample);
            $analysis = $this->analyze();

            if ($analysis !== null && $this->shouldRuleOutGarbage($analysis)) {
                $sample = $this->measureWithoutGarbage($sample);
                $analysis = $this->analyze();
            }
        }

        $report = $this->report($sample, $duration, $analysis, $resets, $exceptionClass);
        $this->dispatchOutcome($report);

        foreach ($this->reporters as $reporter) {
            $this->attempt('reporter', static fn () => $reporter->report($report));
        }

        $report = $report->withGuardFailures($this->failures);
        $this->context->statistics->record($report);

        return $report;
    }

    private function elapsed(): int
    {
        $finishedAt = $this->attempt('clock', $this->clock->nanoseconds(...));

        return $this->startedAt === null || $finishedAt === null ? 0 : max(0, $finishedAt - $this->startedAt);
    }

    private function runResetters(bool $applicationFailed): ResetReport
    {
        if (!$this->context->config->resettersEnabled) {
            return new ResetReport();
        }

        $context = new ResetContext($this->context->workerId, $this->context->requestCount(), $applicationFailed);

        // The registry records resetter failures itself. This covers a custom registry that throws.
        return $this->attempt('resetters', fn (): ResetReport => $this->context->resetters->resetAll($context))
            ?? new ResetReport();
    }

    /**
     * PHP frees reference cycles only now and then, and until it does they look like a leak.
     *
     * Collecting them can be slow, so a worker that really leaks does it once per half history at most.
     */
    private function shouldRuleOutGarbage(MemoryAnalysis $analysis): bool
    {
        $growing = in_array(MemoryPattern::SustainedGrowth, $analysis->patterns, true)
            || in_array(MemoryPattern::PersistentAllocatedGrowth, $analysis->patterns, true);
        $interval = intdiv($this->context->config->sampleSize, 2);

        return $growing && !$this->context->config->collectGarbage && (
            $this->garbageCollectedAt === null
            || $this->context->requestCount() - $this->garbageCollectedAt >= $interval
        );
    }

    private function measureWithoutGarbage(MemorySample $sample): MemorySample
    {
        $this->garbageCollectedAt = $this->context->requestCount();
        $measured = $this->attempt('memory', function () use ($sample): MemorySample {
            gc_collect_cycles();
            gc_mem_caches();

            return $this->collector->measureAgain($sample);
        });

        if ($measured === null) {
            return $sample;
        }

        $this->context->history->replaceNewest($measured);

        return $measured;
    }

    private function analyze(): ?MemoryAnalysis
    {
        $analyzer = $this->analyzer;

        return $analyzer === null ? null : $this->attempt('analyzer', function () use ($analyzer): MemoryAnalysis {
            $recent = $analyzer->analyze(...$this->context->history->samples());

            // Before the history is full, warming up looks the same as a slow leak.
            return $analyzer instanceof LongTermAnalyzer
                && count($this->context->history) === $this->context->config->sampleSize
                    ? $analyzer->analyzeLongTerm($recent, ...$this->context->history->lowPoints())
                    : $recent;
        });
    }

    private function report(
        ?MemorySample $sample,
        int $duration,
        ?MemoryAnalysis $analysis,
        ResetReport $resets,
        ?string $exceptionClass,
    ): RequestMemoryReport {
        return new RequestMemoryReport(
            $this->context->workerId,
            $this->context->requestCount(),
            $sample,
            $duration,
            $analysis,
            $resets,
            $exceptionClass,
            $this->failures,
        );
    }

    private function dispatchOutcome(RequestMemoryReport $report): void
    {
        foreach ($report->resets->results as $result) {
            $this->dispatch($result->hasFailed()
                ? new ResetterFailed($report->workerId, $report->requestNumber, $result)
                : new ResetterExecuted($report->workerId, $report->requestNumber, $result));
        }

        if ($report->sample !== null) {
            $this->dispatch(new RequestMeasured($report->workerId, $report->sample));

            if ($report->analysis?->severity === Severity::Warning) {
                $this->dispatch(new MemoryWarning($report->workerId, $report->sample, $report->analysis));
            } elseif ($report->analysis?->severity === Severity::Critical) {
                $this->dispatch(new MemoryCritical($report->workerId, $report->sample, $report->analysis));
            }
        }

        $this->dispatch(new RequestCompleted($report));
    }

    private function dispatch(GuardEvent $event): void
    {
        foreach ($this->subscribers as $subscriber) {
            $this->attempt('subscriber', static fn () => $subscriber->handle($event));
        }
    }

    /**
     * Runs a part of the guard that must not be able to break the request, and records its failure.
     *
     * @template T
     *
     * @param Closure(): T $operation
     *
     * @return T|null
     */
    private function attempt(string $component, Closure $operation): mixed
    {
        try {
            return $operation();
        } catch (Throwable $failure) {
            $this->failures[] = GuardFailure::in($component, $failure);

            return null;
        }
    }
}
