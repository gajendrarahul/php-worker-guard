<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Unit\DTO;

use PHPUnit\Framework\TestCase;
use PHPWorkerGuard\DTO\ResetReport;
use PHPWorkerGuard\DTO\ResetResult;
use PHPWorkerGuard\Exceptions\InvalidValue;
use RuntimeException;
use stdClass;
use WeakReference;

final class ResetReportTest extends TestCase
{
    public function testEmptyReportHasNoFailures(): void
    {
        $report = new ResetReport();

        self::assertFalse($report->hasFailures());
        self::assertSame([], $report->failures());
        self::assertSame(0, $report->durationNanoseconds());
    }

    public function testCollectsFailuresInOrderAndSumsDurations(): void
    {
        $first = ResetResult::failed('first', 5, new RuntimeException('one'));
        $second = ResetResult::succeeded('second', 7);
        $third = ResetResult::failed('third', 11, new RuntimeException('two'));

        $report = new ResetReport([$first, $second, $third], ['fourth']);

        self::assertTrue($report->hasFailures());
        self::assertSame([$first, $third], $report->failures());
        self::assertSame(23, $report->durationNanoseconds());
        self::assertSame(['fourth'], $report->skipped);
    }

    public function testResetterCannotBeBothRunAndSkipped(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('resetters contains "cache" more than once.');

        new ResetReport([ResetResult::succeeded('cache', 1)], ['cache']);
    }

    public function testResultDescribesSuccessAndFailure(): void
    {
        $success = ResetResult::succeeded('cache', 1);
        $failure = ResetResult::failed('cache', 1, new RuntimeException('broken'));

        self::assertFalse($success->hasFailed());
        self::assertNull($success->failureClass);
        self::assertNull($success->failureMessage);
        self::assertTrue($failure->hasFailed());
        self::assertSame(RuntimeException::class, $failure->failureClass);
        self::assertSame('broken', $failure->failureMessage);
    }

    public function testFailureWithoutAMessageIsStillAFailure(): void
    {
        self::assertTrue(ResetResult::failed('cache', 1, new RuntimeException())->hasFailed());
    }

    public function testAnonymousExceptionDoesNotExposeItsFilePath(): void
    {
        $result = ResetResult::failed('cache', 1, new class () extends RuntimeException {
        });

        self::assertSame('RuntimeException@anonymous', $result->failureClass);
    }

    public function testFailedResultDoesNotRetainTheException(): void
    {
        $payload = new stdClass();
        $reference = WeakReference::create($payload);
        $exception = new class ($payload) extends RuntimeException {
            public function __construct(public readonly stdClass $payload)
            {
                parent::__construct('failed');
            }
        };

        $result = ResetResult::failed('cache', 1, $exception);
        unset($exception, $payload);

        self::assertNull($reference->get());
        self::assertSame('failed', $result->failureMessage);
    }

    public function testRejectsBlankName(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('name must not be blank.');

        ResetResult::succeeded(' ', 1);
    }

    public function testRejectsNegativeDuration(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('durationNanoseconds must be at least 0, got -1.');

        ResetResult::succeeded('cache', -1);
    }
}
