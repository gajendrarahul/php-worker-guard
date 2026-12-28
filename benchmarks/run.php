<?php

declare(strict_types=1);

use PHPWorkerGuard\Configuration\WorkerGuardConfig;
use PHPWorkerGuard\Contracts\MemoryAnalyzer;
use PHPWorkerGuard\Contracts\StateResetter;
use PHPWorkerGuard\DTO\MemoryAnalysis;
use PHPWorkerGuard\DTO\MemoryMetric;
use PHPWorkerGuard\DTO\MemorySample;
use PHPWorkerGuard\DTO\ResetContext;
use PHPWorkerGuard\DTO\Severity;
use PHPWorkerGuard\WorkerGuard;

require __DIR__ . '/../vendor/autoload.php';

/**
 * Measures what the guard adds to one request, with an empty application and empty resetters.
 *
 * Usage: php benchmarks/run.php [--check]
 * With --check, it fails when a median is over its budget.
 */
const REQUESTS = 2_000;
const ROUNDS = 10;

$emptyResetter = new class () implements StateResetter {
    public function reset(ResetContext $context): void
    {
    }
};

$noAnalysis = new class () implements MemoryAnalyzer {
    public function analyze(MemorySample ...$samples): MemoryAnalysis
    {
        return new MemoryAnalysis(Severity::Healthy, MemoryMetric::Used, 0, null);
    }
};

$guard = static function (int $resetters, WorkerGuardConfig $config, ?MemoryAnalyzer $analyzer) use (
    $emptyResetter,
): WorkerGuard {
    $guard = WorkerGuard::create($config, analyzer: $analyzer);

    for ($i = 0; $i < $resetters; $i++) {
        $guard->resetters()->register("resetter-$i", $emptyResetter);
    }

    return $guard;
};

// Name => [guard, budget for the median in microseconds].
$scenarios = [
    'Guard disabled' => [$guard(0, new WorkerGuardConfig(enabled: false), $noAnalysis), 10],
    'Monitoring' => [$guard(0, new WorkerGuardConfig(), $noAnalysis), 50],
    'Monitoring, 5 resetters' => [$guard(5, new WorkerGuardConfig(), $noAnalysis), 75],
    'Monitoring, 20 resetters' => [$guard(20, new WorkerGuardConfig(), $noAnalysis), 150],
    'Monitoring and analysis (default)' => [$guard(0, new WorkerGuardConfig(), null), 150],
    'Analysis of 200 samples' => [$guard(0, new WorkerGuardConfig(sampleSize: 200), null), 500],
];

$times = array_fill_keys(array_keys($scenarios), []);

// Fill the histories first, then alternate between scenarios so that slow moments affect all of them.
for ($round = 0; $round <= ROUNDS; $round++) {
    foreach ($scenarios as $name => [$subject]) {
        $lifecycle = $subject->lifecycle();

        for ($request = 0; $request < REQUESTS; $request++) {
            $start = hrtime(true);
            $lifecycle->beginRequest();
            $lifecycle->endRequest();
            $elapsed = hrtime(true) - $start;

            if ($round > 0) {
                $times[$name][] = $elapsed;
            }
        }
    }
}

$opcache = function_exists('opcache_get_status') && opcache_get_status(false) !== false;
printf(
    "PHP %s %s on %s, opcache %s, %s requests per scenario\n\n",
    PHP_VERSION,
    PHP_ZTS === 1 ? 'ZTS' : 'NTS',
    php_uname('s') . ' ' . php_uname('m'),
    $opcache ? 'on' : 'off',
    number_format(REQUESTS * ROUNDS),
);
printf("%-36s %10s %10s %10s %10s\n", 'Added per request, in microseconds', 'median', 'p95', 'p99', 'budget');

$overBudget = false;

foreach ($scenarios as $name => [, $budget]) {
    $sorted = $times[$name];
    sort($sorted);
    $percentile = static fn (float $rank): float => $sorted[(int) floor($rank * (count($sorted) - 1))] / 1000;
    $overBudget = $overBudget || $percentile(0.5) > $budget;
    printf(
        "%-36s %10.1f %10.1f %10.1f %10d\n",
        $name,
        $percentile(0.5),
        $percentile(0.95),
        $percentile(0.99),
        $budget,
    );
}

exit($overBudget && getopt('', ['check']) !== [] ? 1 : 0);
