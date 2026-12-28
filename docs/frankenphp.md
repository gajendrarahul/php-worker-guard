# FrankenPHP

`php-worker-guard/frankenphp` runs the guard around each request of a [FrankenPHP worker](https://frankenphp.dev/docs/worker/). Do not use it with Laravel Octane, which has [its own adapter](laravel-octane.md).

## Usage

Keep your worker script and its loop. Create a guard before the loop, and call `$worker->handleRequest()` where you called `frankenphp_handle_request()`:

```php
$guard = WorkerGuard::create();
$guard->resetters()->register('current-user', $userResetter);
$worker = new FrankenPhpWorker($guard);

while ($worker->handleRequest($handler)) {
}
```

[examples/frankenphp/worker.php](../examples/frankenphp/worker.php) is a complete script. To run it from the repository, after `composer install`:

```bash
docker run --rm -p 8080:80 -v "$PWD:/repo:ro" \
  -e SERVER_NAME=:80 -e SERVER_ROOT=/repo/examples/frankenphp \
  -e FRANKENPHP_CONFIG="worker /repo/examples/frankenphp/worker.php 2" \
  dunglas/frankenphp:1-php8.2

curl "localhost:8080/worker.php?user=alice"   # Hello alice
curl "localhost:8080/worker.php"              # Hello guest
```

This works only in worker mode. In normal FrankenPHP mode, PHP already discards state after each request, and `handleRequest()` throws FrankenPHP's own error. Outside FrankenPHP, the constructor throws `FrankenPhpUnavailable`.

## Worker identity

FrankenPHP runs the worker script once per thread, so a guard created in the script belongs to exactly one thread. All threads share one process ID, so never use that as the worker ID. `used` and `allocated` memory are measured per thread; RSS covers all threads together.

## When things happen

Measuring starts when the request arrives. Resetters, analysis and reporters run after the response is finished, so they do not delay the client. They do keep the thread busy until they are done, and anything they print is not part of the response.

## When a request goes wrong

- **Uncaught exception**: it reaches FrankenPHP unchanged, cleanup runs, and the worker continues. With `display_errors` on, FrankenPHP adds the error and its stack trace to the response. Catch exceptions in your handler, as the FrankenPHP documentation advises. The guard cannot see exceptions you catch, so the report will not count them as application failures.
- **`exit()`, or a fatal error**: FrankenPHP ends the script and starts a new one. The guard does not report that request and resetters do not run, but no PHP state survives either. A resetter that releases something outside PHP, such as a lock, will not have released it.
- **Failed resetter**: the worker continues with state that may not be clean. To replace it instead, leave the loop when `$worker->lastReport()?->resets->hasFailures()` is true. The guard never does this by itself.

## Tested with

FrankenPHP 1.14.3 images for PHP 8.2, 8.3, 8.4 and 8.5: one and four worker threads, concurrent requests, exceptions, `exit()`, failed cleanup and a real leak. Run the tests with `composer test:runtime`; set `FRANKENPHP_IMAGE` to choose another image.
