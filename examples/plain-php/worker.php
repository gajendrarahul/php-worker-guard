<?php

declare(strict_types=1);

use PHPWorkerGuard\Contracts\StateResetter;
use PHPWorkerGuard\DTO\ResetContext;
use PHPWorkerGuard\Reporting\LogReporter;
use PHPWorkerGuard\WorkerGuard;

require __DIR__ . '/../../vendor/autoload.php';

/**
 * Run with: php examples/plain-php/worker.php
 *
 * A loop stands in for a real worker. The same objects serve every request, as they would there.
 */
final class CurrentUser implements StateResetter
{
    public ?string $name = null;

    public function reset(ResetContext $context): void
    {
        $this->name = null;
    }
}

$user = new CurrentUser();
$guard = WorkerGuard::create(reporters: [
    new LogReporter(static function (string $level, string $message): void {
        echo "  [$level] $message\n";
    }),
]);
$guard->resetters()->register('current-user', $user);

foreach (['alice', null, 'bob', null] as $login) {
    $guard->lifecycle()->beginRequest();

    try {
        $user->name = $login ?? $user->name;
        echo 'Hello ', $user->name ?? 'guest', "\n";
    } finally {
        $guard->lifecycle()->endRequest();
    }
}
