<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Fixtures;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Extends the real PSR-3 base class, to prove that LogReporter works with any PSR-3 logger.
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: mixed, message: string, context: array<array-key, mixed>}> */
    public array $records = [];

    /**
     * @param array<array-key, mixed> $context
     */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
    }
}
