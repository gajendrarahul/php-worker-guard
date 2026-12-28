<?php

declare(strict_types=1);

use App\UnsafeState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use PHPWorkerGuard\Events\RequestCompleted;
use PHPWorkerGuard\Reporting\ReportFormatter;
use PHPWorkerGuard\WorkerGuard;

Event::listen(static function (RequestCompleted $event): void {
    UnsafeState::$previousReport = (new ReportFormatter())->toArray($event->report);
});

Route::get('/state', static function (Request $request, WorkerGuard $guard): JsonResponse {
    UnsafeState::$user = $request->has('user') ? $request->string('user')->toString() : UnsafeState::$user;
    UnsafeState::$failNextReset = $request->boolean('fail_reset');

    if ($request->has('hold')) {
        UnsafeState::$held[] = str_repeat('x', $request->integer('hold') * 1024);
    }

    // Octane restores the configuration for each request. This shows that it still does.
    $marker = config('app.marker');
    config()->set('app.marker', 'changed');
    usleep($request->integer('sleep') * 1000);

    match ($request->string('end')->toString()) {
        'throw' => throw new RuntimeException('application failed'),
        'missing' => abort(404),
        'exit' => exit(0),
        'fail_after_response' => app()->terminating(static fn () => throw new LogicException('terminating failed')),
        default => null,
    };

    return new JsonResponse([
        'worker' => $guard->context()->workerId,
        'request' => $guard->context()->requestCount(),
        'pid' => getmypid(),
        'user' => UnsafeState::$user,
        'resets' => UnsafeState::$resets,
        'marker' => $marker,
        'previous' => UnsafeState::$previousReport,
    ]);
});
