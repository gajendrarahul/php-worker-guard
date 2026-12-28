<?php

declare(strict_types=1);

namespace PHPWorkerGuard;

use PHPWorkerGuard\Analysis\ThresholdMemoryAnalyzer;
use PHPWorkerGuard\Configuration\WorkerGuardConfig;
use PHPWorkerGuard\Contracts\Clock;
use PHPWorkerGuard\Contracts\DiagnosticReporter;
use PHPWorkerGuard\Contracts\EventSubscriber;
use PHPWorkerGuard\Contracts\MemoryAnalyzer;
use PHPWorkerGuard\Contracts\MemoryProvider;
use PHPWorkerGuard\Contracts\PeakMemoryResetter;
use PHPWorkerGuard\Contracts\RequestLifecycle;
use PHPWorkerGuard\Contracts\StateResetterRegistry;
use PHPWorkerGuard\DTO\MemoryMetric;
use PHPWorkerGuard\Exceptions\InvalidValue;
use PHPWorkerGuard\Lifecycle\WorkerContext;
use PHPWorkerGuard\Lifecycle\WorkerRequestLifecycle;
use PHPWorkerGuard\Memory\Monitoring\MemoryCollector;
use PHPWorkerGuard\Memory\Monitoring\MemoryHistory;
use PHPWorkerGuard\Memory\Providers\LinuxRssReader;
use PHPWorkerGuard\Memory\Providers\PhpMemoryProvider;
use PHPWorkerGuard\Memory\Providers\PhpPeakMemoryResetter;
use PHPWorkerGuard\Registry\PrioritizedStateResetterRegistry;
use PHPWorkerGuard\Support\MonotonicClock;

/**
 * Entry point of the package. Create one when a worker starts, and keep it for the worker's whole life.
 */
final readonly class WorkerGuard
{
    private function __construct(
        private WorkerContext $context,
        private RequestLifecycle $lifecycle,
    ) {
    }

    /**
     * Creates a guard for one worker instance.
     *
     * @param string|null              $workerId    Unique worker name. Generated when null.
     * @param MemoryAnalyzer|null      $analyzer    Uses the configured thresholds when null.
     * @param list<EventSubscriber>    $subscribers
     * @param list<DiagnosticReporter> $reporters
     * @param MemoryProvider|null      $memory      Reads PHP's counters when null, and also process RSS when
     *                                              that is the configured metric.
     *
     * @throws InvalidValue When the worker ID is blank.
     */
    public static function create(
        WorkerGuardConfig $config = new WorkerGuardConfig(),
        ?string $workerId = null,
        ?MemoryAnalyzer $analyzer = null,
        array $subscribers = [],
        array $reporters = [],
        ?MemoryProvider $memory = null,
        PeakMemoryResetter $peak = new PhpPeakMemoryResetter(),
        Clock $clock = new MonotonicClock(),
    ): self {
        $context = new WorkerContext(
            $workerId ?? 'worker-' . bin2hex(random_bytes(8)),
            $config,
            new PrioritizedStateResetterRegistry($clock, $config->stopOnResetterFailure),
            new MemoryHistory($config->sampleSize, $config->memoryMetric),
        );

        $memory ??= new PhpMemoryProvider(
            $config->memoryMetric === MemoryMetric::Rss ? new LinuxRssReader() : null,
        );

        return new self($context, new WorkerRequestLifecycle(
            $context,
            new MemoryCollector($memory, $peak),
            $clock,
            $analyzer ?? new ThresholdMemoryAnalyzer($config),
            $subscribers,
            $reporters,
        ));
    }

    /**
     * Returns the registry to add state resetters to.
     */
    public function resetters(): StateResetterRegistry
    {
        return $this->context->resetters;
    }

    /**
     * Returns the lifecycle to call around each request.
     */
    public function lifecycle(): RequestLifecycle
    {
        return $this->lifecycle;
    }

    /**
     * Returns this worker's identity, request count, memory history, statistics and settings.
     */
    public function context(): WorkerContext
    {
        return $this->context;
    }
}
