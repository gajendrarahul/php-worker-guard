# Leak detection

After every request the guard looks at the memory history and gives a severity: `Healthy`, `Warning` or `Critical`. It also names the patterns it saw. A pattern is a reason to investigate, not proof of a leak. The guard never stops a worker.

## Patterns

- **`AbnormalRequestAllocation`**: the latest request needed at least `warning_threshold` more memory at its peak than it started with. Critical from `critical_threshold`.
- **`SustainedGrowth`**: memory after cleanup kept rising through the whole history, by at least `growth_threshold`. Critical from `critical_threshold`.
- **`PersistentAllocatedGrowth`**: the same, for memory PHP reserved from the system. Fragmentation can cause this without a leak, so it is a warning at most. High but stable reserved memory is healthy.
- **`RepeatedPositiveDeltas`**: at least `consecutive_samples` requests in a row each kept some memory. This is normal while caches fill, so it does not raise the severity.

With no pattern, changes in memory are treated as normal.

## How sustained growth is recognized

The history is split into four parts, and the lowest memory level of each part is compared. Growth counts only if every part is higher than the one before and no single rise makes up more than half of the total. This ignores:

- a spike, because it does not raise the lowest level;
- warm-up, because it stops;
- a cache that loads once, because it is one jump.

Growth is judged once the history is full, because until then warming up looks the same as a leak. The exception is growth that has already reached `critical_threshold`: it counts from 8 samples, so a fast leak is not missed.

## The smallest leak it can find

Only growth inside the history counts, measured from its first part to its last, which is about three quarters of it. So the smallest steady leak that causes a warning is roughly:

    growth_threshold / (0.75 × sample_size) per request

With the defaults that is **about 0.8 MiB per request**. A smaller leak shows up only as `RepeatedPositiveDeltas` while severity stays healthy, although it can still exhaust a worker over thousands of requests. To find smaller leaks, lower the threshold or keep more samples:

    growth_threshold 1 MiB,  sample_size 200  →  about 7 KiB per request

Sensitive settings also react to harmless growth. Several caches loading at different times can look like a leak, so expect some false alarms and keep `sample_size` well above the number of requests your application needs to warm up. If you use many reference cycles, it should also cover several garbage collection runs.

Each sample takes about 0.7 KB, and analysis time grows with the history.

A leak that happens only now and then, less than once per quarter of the history, also needs a larger `sample_size`.

## When you get a warning

1. Check which resetters ran, and whether any failed.
2. Look for services, static properties and caches that keep data between requests, and register a [resetter](state-resetters.md) for each.
3. Turn on `garbage_collection`. If the growth stops, the memory was held by reference cycles that PHP would have freed later.

A warning repeats on every request until the growth leaves the history.

## Your own analyzer

Implement `MemoryAnalyzer` and pass it as `WorkerGuard::create(analyzer: ...)`. `MemoryStatistics::of($metric, $samples)` gives you the figures used here.
