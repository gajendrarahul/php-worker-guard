# Request lifecycle

Create one `WorkerGuard` when a worker starts and keep it for the worker's whole life. Call `beginRequest()` before each request and `endRequest()` after it, in a `finally` block.

To record that the application failed, pass its exception. The guard keeps only the class name.

```php
$guard->lifecycle()->beginRequest();
$exception = null;

try {
    $application->handle($request);
} catch (Throwable $exception) {
    throw $exception;
} finally {
    $report = $guard->lifecycle()->endRequest($exception);
}
```

## States

`Idle` → `RequestActive` → `RequestFinalizing` → `Idle`. Any other move throws `InvalidLifecycleTransition`. Beginning twice, ending twice, and ending without beginning are programming errors, so they are not hidden.

## Order of work

`beginRequest()`:

1. Send `RequestStarted`.
2. Reset the memory peak and take the first reading.
3. Start timing.

`endRequest()`:

1. Stop timing and take the second reading.
2. Run the resetters.
3. Collect reference cycles, if configured.
4. Take the third reading and add the sample to the history.
5. [Analyze](leak-detection.md) the history.
6. Send events, then call the reporters.

Analysis comes after the resetters, so memory they free is not mistaken for growth. Events and reporters come last, so they cannot disturb the readings.

## Failures

`endRequest()` does not throw for a failure during cleanup, so it cannot replace an application exception. Look in the returned report:

- `$report->resets->failures()`: resetters that threw. State may have leaked, so the integration should decide whether to stop the worker.
- `$report->guardFailures`: a memory provider, clock, analyzer, subscriber or reporter that threw. Reporters see the failures recorded up to that point. The returned report has all of them.

`exit()` inside the application skips `finally` blocks, so `endRequest()` does not run. What follows depends on the runtime; [FrankenPHP](frankenphp.md) replaces the worker.

## Events

Pass `EventSubscriber` objects to `WorkerGuard::create()`. Each receives every event:

`RequestStarted`, `ResetterExecuted` or `ResetterFailed` for each resetter that ran, `RequestMeasured`, `MemoryWarning` or `MemoryCritical` when the analysis says so, and `RequestCompleted`.

Resetter events are sent after all resetters have run.

## Reports

- `ReportFormatter::toArray()` and `toJson()` turn a report into plain data.
- `LogReporter` writes to any PSR-3 logger: `new LogReporter($logger->log(...))`. The package does not require `psr/log`.
- Log levels: `critical` or `warning` by severity, `error` when a resetter or the guard failed, otherwise `debug`.
- Reports contain no request data, but they do copy the messages of exceptions thrown by resetters and guard components.

## Worker statistics

`$guard->context()->statistics` counts warnings, critical results, failed cleanups and guard failures since the worker started.

## Worker identity

The worker ID is random unless you pass one. Do not use the process ID: several worker threads can share a process.
