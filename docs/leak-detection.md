# Leak detection

After every request the guard looks at the memory history and gives a severity: `Healthy`, `Warning` or `Critical`. It also names the patterns it saw. A pattern is a reason to investigate, not proof of a leak. The guard never stops a worker.

## Patterns

- **`AbnormalRequestAllocation`**: the latest request needed at least `warning_threshold` more memory at its peak than it started with. Critical from `critical_threshold`.
- **`SustainedGrowth`**: memory after cleanup kept rising by at least `growth_threshold`, either through the recent requests or over the worker's whole life. Critical from `critical_threshold`.
- **`PersistentAllocatedGrowth`**: the same, for memory PHP reserved from the system. Fragmentation can cause this without a leak, so it is a warning at most. High but stable reserved memory is healthy.
- **`RepeatedPositiveDeltas`**: at least `consecutive_samples` requests in a row each kept some memory. This is normal while caches fill, so it does not raise the severity.

With no pattern, changes in memory are treated as normal.

## How sustained growth is recognized

The guard looks at two periods: the recent requests, as many as `sample_size`, and the worker's whole life, for which it keeps at most 32 low points. Each period is split into four parts, and the lowest memory level of each part is compared. Growth counts only if every part is higher than the one before and no single rise makes up more than half of the total. This ignores:

- a spike, because it does not raise the lowest level;
- warm-up, because it stops;
- a cache that loads once, because it is one jump.

Growth is judged once the worker has served `sample_size` requests, because until then warming up looks the same as a leak. The exception is growth that has already reached `critical_threshold`: it counts from 8 samples, so a fast leak is not missed.

## Garbage that PHP has not freed yet

Objects that refer to each other stay in memory until PHP's garbage collector runs, sometimes for hundreds of requests. Before the guard reports growth, it runs the collector and measures again, so this is not mistaken for a leak. It does so only when growth is suspected, after the response, and at most once per half of `sample_size` requests. It also runs the collector once before a worker's first request, so that garbage from starting the worker does not hide growth.

## When a leak is found

Any steady leak is found once it adds up. Growth is measured from the first part of a period to its last, so the warning comes when the worker has gained about:

    growth_threshold / 0.75

With the defaults that is **about 40 MiB**: after roughly 400 requests for a leak of 100 KiB per request, or 4,000 for 10 KiB. A leak of 0.8 MiB per request or more is found within the recent requests, even in a worker that was healthy for a long time.

Keep `growth_threshold` well below the free part of your `memory_limit`, or the worker runs out of memory before the warning. A lower threshold warns earlier but also reacts to caches that are still filling. A cache that fills slowly and then stops can cause warnings until the worker has served about twice as many requests.

Two cases can go unnoticed:

- a worker that is replaced after a few hundred requests may never gain enough to be reported;
- a slow leak that starts late in a worker's life is found only after it has lasted much longer than the healthy part.

## When you get a warning

1. Check which resetters ran, and whether any failed.
2. Look for services, static properties and caches that keep data between requests, and register a [resetter](state-resetters.md) for each.

A warning repeats on every request while the growth continues.

## Your own analyzer

Implement `MemoryAnalyzer`, or `LongTermAnalyzer` to also judge the worker's whole life, and pass it as `WorkerGuard::create(analyzer: ...)`. `MemoryStatistics::of($metric, $samples)` gives you the figures used here.
