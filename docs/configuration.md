# Configuration

```php
use PHPWorkerGuard\Configuration\WorkerGuardConfig;
use PHPWorkerGuard\WorkerGuard;

$config = WorkerGuardConfig::fromArray([
    'enabled' => true,
    'monitoring' => [
        'enabled' => true,
        'memory_metric' => 'used',
        'sample_size' => 50,
        'warning_threshold' => 10 * 1024 * 1024,
        'critical_threshold' => 50 * 1024 * 1024,
        'growth_threshold' => 30 * 1024 * 1024,
        'consecutive_samples' => 5,
    ],
    'resetters' => [
        'enabled' => true,
        'stop_on_failure' => false,
    ],
    'garbage_collection' => [
        'enabled' => false,
    ],
]);

$guard = WorkerGuard::create($config);
```

These are the defaults. The thresholds are starting points, so adjust them to your application; see [leak detection](leak-detection.md). You can leave out any option, or use named arguments: `new WorkerGuardConfig(sampleSize: 100)`.

- `enabled`: `false` turns off everything, **including the resetters**. Only the lifecycle order is still checked.
- `monitoring.enabled`: `false` stops memory readings. Resetters still run.
- `monitoring.memory_metric`: the metric to analyze: `used`, `allocated` or `rss`. `rss` needs Linux and covers the whole process, including other worker threads. If it cannot be read, the analysis has a `sampleCount` of 0.
- `monitoring.sample_size`: how many recent requests the guard remembers one by one. At least 8.
- `monitoring.warning_threshold`: bytes one request may need at its peak before it causes a warning. Not above `critical_threshold`.
- `monitoring.critical_threshold`: bytes one request may need, or a worker may gain, before it is critical.
- `monitoring.growth_threshold`: bytes of sustained growth, in recent requests or over the worker's life, that cause a warning.
- `monitoring.consecutive_samples`: how many requests in a row must keep memory to be noted. From 2 to `sample_size`.
- `resetters.enabled`: `false` leaves application state in place between requests.
- `resetters.stop_on_failure`: see [state resetters](state-resetters.md).
- `garbage_collection.enabled`: runs `gc_collect_cycles()` after the resetters of every request, which can be slow.

Unknown options and wrong types throw `InvalidConfiguration`. Values are not converted, so cast environment variables first. Settings cannot change after creation.

Logging has no option: pass a `LogReporter` to turn it on.
