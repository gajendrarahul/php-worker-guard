# Memory monitoring

## Measurements

| Metric | Source | Covers |
|---|---|---|
| `used` | `memory_get_usage(false)` | Memory in use by PHP code |
| `allocated` | `memory_get_usage(true)` | Memory PHP has reserved from the system, in chunks of 2 MiB or more |
| `rss` | `VmRSS` in `/proc/self/status` | The whole operating-system process |

`used` is the default for analysis. `allocated` hides small changes and can stay high after memory is freed, so a high value alone does not mean a leak.

`rss` is off unless you pass a reader. It works only on Linux and is `null` elsewhere, never zero. When several worker threads share a process, it includes all of them.

```php
use PHPWorkerGuard\Memory\Providers\LinuxRssReader;
use PHPWorkerGuard\Memory\Providers\PhpMemoryProvider;

$provider = new PhpMemoryProvider();                     // PHP's own figures
$provider = new PhpMemoryProvider(new LinuxRssReader()); // plus process RSS

$snapshot = $provider->snapshot();
```

## Peak memory per request

PHP's peak normally covers the worker's whole life. Call `PhpPeakMemoryResetter::resetPeak()` before the first snapshot of a request to limit it to that request. This also resets the peak that any other tool in the same worker reads.

`MemorySample::applicationPeakIncrease()` gives how far memory rose while the application ran, including memory it freed again. RSS has no per-request peak.

## Deltas

- `applicationDelta()`: change while the application ran, before resetters.
- `retainedDelta()`: change that remains after resetters.

Both can be negative. One positive delta is not a leak: caches, autoloading and compiled templates all grow at first.

## History

`MemoryHistory` keeps the newest samples up to a fixed capacity and drops the oldest. Create one per worker instance. It holds only numbers, about 33 KB for 50 samples. That memory is itself visible as growth between requests until the history is full.

## Cost

Median time per snapshot on PHP 8.2 CLI under WSL2: about 0.3 µs, or about 5 µs with RSS. This was a quick local measurement, not the full benchmark planned for release.
