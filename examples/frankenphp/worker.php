<?php

declare(strict_types=1);

use PHPWorkerGuard\Contracts\StateResetter;
use PHPWorkerGuard\DTO\ResetContext;
use PHPWorkerGuard\FrankenPHP\FrankenPhpWorker;
use PHPWorkerGuard\Reporting\LogReporter;
use PHPWorkerGuard\WorkerGuard;

require __DIR__ . '/../../vendor/autoload.php';

final class CurrentUser implements StateResetter
{
    public ?string $name = null;

    public function reset(ResetContext $context): void
    {
        $this->name = null;
    }
}

// Runs once per worker thread.
$user = new CurrentUser();
$log = static function (string $level, string $message): void {
    error_log("[$level] $message");
};
$guard = WorkerGuard::create(reporters: [new LogReporter($log)]);
$guard->resetters()->register('current-user', $user);
$worker = new FrankenPhpWorker($guard);

// Runs for every request.
$handler = static function () use ($user): void {
    try {
        if (is_string($_GET['user'] ?? null)) {
            $user->name = $_GET['user'];
        }

        header('Content-Type: text/plain');
        echo 'Hello ', $user->name ?? 'guest', "\n";
    } catch (Throwable $exception) {
        http_response_code(500);
        error_log((string) $exception);
    }
};

while ($worker->handleRequest($handler)) {
    // Replace this worker if its state could not be cleaned. FrankenPHP starts a new one.
    if ($worker->lastReport()?->resets->hasFailures() === true) {
        break;
    }
}
