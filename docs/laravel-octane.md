# Laravel Octane

`php-worker-guard/laravel-octane` runs the guard around each request of a [Laravel Octane](https://laravel.com/docs/octane) worker. Do not add `php-worker-guard/frankenphp` as well, even when Octane runs on FrankenPHP.

It requires Laravel 12 or 13 and Octane 2.27 or newer. Older Octane versions have published security advisories.

## Setup

```bash
composer require php-worker-guard/laravel-octane
```

Laravel discovers the service provider by itself. Publish the configuration to change it:

```bash
php artisan vendor:publish --tag=worker-guard-config
```

Then list your resetters in `config/worker-guard.php`:

```php
'resetters' => [
    'register' => [
        'current-tenant' => App\Support\TenantResetter::class,
        'cart' => ['class' => App\Support\CartResetter::class, 'priority' => 100],
    ],
],
```

You can also register them in a service provider:

```php
$this->callAfterResolving(WorkerGuard::class, function (WorkerGuard $guard): void {
    $guard->resetters()->register('cart', new CartResetter());
});
```

Check the result before you deploy:

```bash
php artisan worker-guard:diagnose
```

It fails when workers could not start with the configuration, so it can stop a bad deployment. It cannot show the memory of running workers, because it is a separate process.

The other options are described in [configuration](configuration.md). `logging` is specific to Laravel: problems go to your log, and healthy requests only when `healthy_requests` is on.

## What needs a resetter

Octane already resets Laravel's own services and gives each request a fresh copy of the application. The guard does not touch any of that. State that survives, and may need a resetter:

- static properties;
- singletons created while the worker starts, for example in a service provider's `boot()` method;
- objects that such singletons or static properties hold.

## Writing a resetter

A resetter runs after Octane has released the request. By then, Laravel's managers may still point to the application copy that Octane has emptied. **Do not use facades such as `Cache` or `DB` in a resetter**: they can fail with `Target class [config] does not exist`. Clear your own objects and static properties instead.

Resetters are created once, when the worker starts. Anything they receive through the constructor then lives as long as the worker, so inject only services that already do.

## Order of events

- `WorkerStarting`: the guard is created, once per worker.
- `RequestReceived`: the request begins, after Octane has prepared the application.
- `OperationReleased`: memory is measured, resetters run and the report is written. The response has been sent by then.

`RequestTerminated` is not used, because Octane does not send it when a request fails. Tasks and ticks are not measured, and resetters do not run after them.

An exception counts as an application failure when it leads to a 5xx response or happens after the response. Missing pages and validation errors do not count.

`exit()` and `dd()` end the worker script. Under FrankenPHP a new worker replaces it, so no state survives, but resetters do not run and that request is not reported.

## Events

The guard's events are also Laravel events:

```php
Event::listen(function (MemoryWarning $event): void {
    // $event->workerId, $event->sample, $event->analysis
});
```

They are sent at the same point as the resetters, so the warning about facades applies to listeners too.

## Tested with

Real servers started with `artisan octane:start --server=frankenphp`: Laravel 12 on PHP 8.2 to 8.5, and Laravel 13 on PHP 8.5. RoadRunner and Swoole send the same events but **have not been tested**.
