# State resetters

A persistent worker keeps your objects alive between requests. A resetter clears one piece of state that must not reach the next request. The package only runs resetters you register; it never searches for or changes application state itself.

```php
use PHPWorkerGuard\Contracts\StateResetter;
use PHPWorkerGuard\DTO\ResetContext;
use PHPWorkerGuard\Registry\PrioritizedStateResetterRegistry;
use PHPWorkerGuard\Support\MonotonicClock;

final readonly class UserContextResetter implements StateResetter
{
    public function __construct(private UserContext $users)
    {
    }

    public function reset(ResetContext $context): void
    {
        $this->users->forget();
    }
}

$registry = new PrioritizedStateResetterRegistry(new MonotonicClock());
$registry->register('user-context', new UserContextResetter($users), priority: 100);

$report = $registry->resetAll(new ResetContext('worker-1', requestNumber: 1));
```

Create one registry per worker instance.

## Order

Higher priorities run first. Resetters with equal priority run in the order they were registered. Changes made to the registry during a run apply from the next run.

## Failures

- Anything a resetter throws is caught and recorded in the `ResetReport`. The other resetters still run.
- `new PrioritizedStateResetterRegistry($clock, stopOnFailure: true)` stops at the first failure and lists the rest in `$report->skipped`. Skipped resetters leave their state in place for the next request, so use this only if you also stop the worker.
- Always check `$report->hasFailures()` when you call the registry yourself. It records failures but does not log them or act on them. With `WorkerGuard`, a `LogReporter` logs them.
- The report keeps the exception's class and message. Do not put secrets in those messages.
- Calling `resetAll()` from inside a resetter fails with `ResetAlreadyRunning`, recorded like any other failure.

## Limits

- `exit()`, a fatal error or running out of memory inside a resetter cannot be caught, and ends the run.
- There is no timeout. A resetter that hangs blocks the worker.
