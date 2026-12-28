# PHP Worker Guard

Memory diagnostics and explicit state resetting for persistent PHP workers.

**Status: early development, not ready for production.** The core works in plain PHP: it measures memory, runs state resetters, looks for memory growth and reports on each request. The [FrankenPHP](docs/frankenphp.md) and [Laravel Octane](docs/laravel-octane.md) adapters are tested against real servers.

```php
use PHPWorkerGuard\Reporting\LogReporter;
use PHPWorkerGuard\WorkerGuard;

// Once, when the worker starts:
$guard = WorkerGuard::create(reporters: [new LogReporter($logger->log(...))]);
$guard->resetters()->register('user-context', new UserContextResetter($users), priority: 100);

// Around every request:
$guard->lifecycle()->beginRequest();

try {
    $application->handle($request);
} finally {
    $guard->lifecycle()->endRequest();
}
```

Documentation: [lifecycle](docs/lifecycle.md), [configuration](docs/configuration.md), [state resetters](docs/state-resetters.md), [leak detection](docs/leak-detection.md), [memory monitoring](docs/memory-monitoring.md), [FrankenPHP](docs/frankenphp.md), [Laravel Octane](docs/laravel-octane.md), [performance](docs/performance.md). Runnable examples are in [`examples`](examples).

## Installation

Install the one package that fits your application. The adapters bring the core with them.

```bash
composer require php-worker-guard/laravel-octane  # Laravel Octane
composer require php-worker-guard/frankenphp      # FrankenPHP without Octane
composer require php-worker-guard/core            # any other worker
```

## Packages

- `packages/core` (`php-worker-guard/core`): framework-independent core. Requires PHP 8.2+ and nothing else.
- `packages/frankenphp` (`php-worker-guard/frankenphp`): adapter for FrankenPHP worker mode.
- `packages/laravel-octane` (`php-worker-guard/laravel-octane`): adapter for Laravel Octane.

## Design rules

- Contracts and DTOs never depend on services, frameworks or runtimes. `DependencyBoundaryTest` enforces this.
- All sizes are integer bytes and all durations are integer nanoseconds.
- Memory analysis runs after the resetters, so memory they free is not reported as growth.
- `RequestLifecycle::endRequest()` records failures of resetters and of the guard itself in its report rather than throwing them, so it cannot replace an application exception when called from `finally`.
- Reports keep the class and message of an exception, never the exception itself, because its trace can retain request objects. Messages are copied as they are: do not put secrets in exceptions thrown by resetters.

## What the memory numbers mean

- `used`: `memory_get_usage(false)`, memory in use by PHP code. The default metric for analysis.
- `allocated`: `memory_get_usage(true)`, memory PHP has reserved from the system. It moves in chunks of 2 MiB or more, so small changes do not show.
- `rss`: resident memory of the whole operating-system process, when available. If several worker threads share a process, it does not describe one worker.

## Development

```bash
composer install
composer ci      # validate, code style, PHPStan, PHPUnit
composer test:runtime  # tests against real servers, needs Docker
composer format  # fix code style
composer benchmark  # time added per request
```

See [contributing](CONTRIBUTING.md), [security](SECURITY.md) and [releasing](docs/releasing.md).
