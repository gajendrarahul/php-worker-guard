<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Unit\Registry;

use PHPUnit\Framework\TestCase;
use PHPWorkerGuard\DTO\ResetContext;
use PHPWorkerGuard\DTO\ResetResult;
use PHPWorkerGuard\Exceptions\DuplicateResetter;
use PHPWorkerGuard\Exceptions\InvalidValue;
use PHPWorkerGuard\Exceptions\ResetAlreadyRunning;
use PHPWorkerGuard\Registry\PrioritizedStateResetterRegistry;
use PHPWorkerGuard\Tests\Fixtures\CallbackResetter;
use PHPWorkerGuard\Tests\Fixtures\ManualClock;
use RuntimeException;
use Throwable;
use TypeError;

final class PrioritizedStateResetterRegistryTest extends TestCase
{
    private ManualClock $clock;

    private PrioritizedStateResetterRegistry $registry;

    protected function setUp(): void
    {
        $this->clock = new ManualClock();
        $this->registry = new PrioritizedStateResetterRegistry($this->clock);
    }

    public function testEmptyRegistryReturnsAnEmptyReport(): void
    {
        $report = $this->registry->resetAll(self::context());

        self::assertSame([], $report->results);
        self::assertSame([], $report->skipped);
    }

    public function testRunsHighestPriorityFirstAndKeepsRegistrationOrderForTies(): void
    {
        $this->registry->register('low', self::noop(), -10);
        $this->registry->register('tie-1', self::noop());
        $this->registry->register('high', self::noop(), 100);
        $this->registry->register('tie-2', self::noop());
        $this->registry->register('tie-3', self::noop());

        self::assertSame(['high', 'tie-1', 'tie-2', 'tie-3', 'low'], $this->registry->names());
        self::assertSame($this->registry->names(), $this->namesRun());
    }

    public function testResetterRegisteredAgainMovesBehindItsTies(): void
    {
        $this->registry->register('a', self::noop());
        $this->registry->register('b', self::noop());
        $this->registry->unregister('a');
        $this->registry->register('a', self::noop());

        self::assertSame(['b', 'a'], $this->namesRun());
    }

    public function testPassesTheContextToEachResetter(): void
    {
        $context = self::context();
        $received = null;
        $this->registry->register('a', new CallbackResetter(static function (ResetContext $given) use (&$received): void {
            $received = $given;
        }));

        $this->registry->resetAll($context);

        self::assertSame($context, $received);
    }

    public function testDuplicateNameIsRefusedAndKeepsTheOriginal(): void
    {
        $calls = [];
        $this->registry->register('cache', self::recorder($calls, 'original'));

        try {
            $this->registry->register('cache', self::recorder($calls, 'replacement'), 5);
            self::fail('A duplicate name must be refused.');
        } catch (DuplicateResetter $exception) {
            self::assertSame('A state resetter named "cache" is already registered.', $exception->getMessage());
        }

        $this->registry->resetAll(self::context());

        self::assertSame(['original'], $calls);
    }

    public function testBlankNameIsRefused(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('name must not be blank.');

        $this->registry->register("\t", self::noop());
    }

    public function testNumericNamesStayDistinctStrings(): void
    {
        $this->registry->register('1', self::noop());
        $this->registry->register('01', self::noop());

        self::assertSame(['1', '01'], $this->namesRun());
        self::assertTrue($this->registry->has('1'));
        self::assertFalse($this->registry->has('1.0'));
        self::assertTrue($this->registry->unregister('1'));
        self::assertSame(['01'], $this->namesRun());
    }

    public function testUnregisterReportsWhetherSomethingWasRemoved(): void
    {
        $this->registry->register('cache', self::noop());

        self::assertTrue($this->registry->unregister('cache'));
        self::assertFalse($this->registry->unregister('cache'));
        self::assertFalse($this->registry->has('cache'));
        self::assertSame([], $this->namesRun());
    }

    public function testContinuesAfterFailuresAndReportsEveryOutcome(): void
    {
        $this->registry->register('exception', self::failing(new RuntimeException('no connection')));
        $this->registry->register('fine', self::noop());
        $this->registry->register('error', self::failing(new TypeError('bad type')));
        $this->registry->register('last', self::noop());

        $report = $this->registry->resetAll(self::context());

        self::assertSame(['exception', 'fine', 'error', 'last'], self::names($report->results));
        self::assertSame(['exception', 'error'], self::names($report->failures()));
        self::assertSame(RuntimeException::class, $report->results[0]->failureClass);
        self::assertSame('no connection', $report->results[0]->failureMessage);
        self::assertSame(TypeError::class, $report->results[2]->failureClass);
        self::assertSame([], $report->skipped);
    }

    public function testCanStopAtTheFirstFailureAndListsWhatWasSkipped(): void
    {
        $this->registry = new PrioritizedStateResetterRegistry($this->clock, stopOnFailure: true);
        $calls = [];
        $this->registry->register('first', self::recorder($calls, 'first'));
        $this->registry->register('broken', self::failing(new RuntimeException()));
        $this->registry->register('third', self::recorder($calls, 'third'));
        $this->registry->register('fourth', self::recorder($calls, 'fourth'));

        $report = $this->registry->resetAll(self::context());

        self::assertSame(['first'], $calls);
        self::assertSame(['first', 'broken'], self::names($report->results));
        self::assertSame(['third', 'fourth'], $report->skipped);
    }

    public function testTimesEachResetterIncludingFailedOnes(): void
    {
        $this->registry->register('slow', new CallbackResetter(fn () => $this->clock->advance(500)));
        $this->registry->register('broken', new CallbackResetter(function (): void {
            $this->clock->advance(70);

            throw new RuntimeException();
        }));
        $this->registry->register('instant', self::noop());

        $report = $this->registry->resetAll(self::context());

        self::assertSame([500, 70, 0], array_map(
            static fn (ResetResult $result): int => $result->durationNanoseconds,
            $report->results,
        ));
    }

    public function testClockRunningBackwardsDoesNotInterruptCleanup(): void
    {
        $this->registry->register('a', new CallbackResetter(fn () => $this->clock->advance(-50)));
        $this->registry->register('b', self::noop());

        $report = $this->registry->resetAll(self::context());

        self::assertSame(['a', 'b'], self::names($report->results));
        self::assertSame(0, $report->durationNanoseconds());
        self::assertFalse($report->hasFailures());
    }

    public function testChangesMadeDuringARunApplyFromTheNextRun(): void
    {
        $this->registry->register('a', new CallbackResetter(function (): void {
            $this->registry->unregister('b');

            if (!$this->registry->has('c')) {
                $this->registry->register('c', self::noop());
            }
        }));
        $this->registry->register('b', self::noop());

        self::assertSame(['a', 'b'], $this->namesRun());
        self::assertSame(['a', 'c'], $this->namesRun());
    }

    public function testNestedRunIsRecordedAsAFailureAndTheRegistryStaysUsable(): void
    {
        $this->registry->register('nested', new CallbackResetter(function (ResetContext $context): void {
            $this->registry->resetAll($context);
        }));
        $this->registry->register('other', self::noop());

        foreach ([1, 2] as $ignored) {
            $report = $this->registry->resetAll(self::context());

            self::assertSame(['nested', 'other'], self::names($report->results));
            self::assertSame(['nested'], self::names($report->failures()));
            self::assertSame(ResetAlreadyRunning::class, $report->results[0]->failureClass);
        }
    }

    public function testRegistriesAreIndependent(): void
    {
        $other = new PrioritizedStateResetterRegistry($this->clock);
        $this->registry->register('cache', self::noop());

        self::assertFalse($other->has('cache'));
        self::assertSame([], $other->resetAll(self::context())->results);
    }

    private static function context(): ResetContext
    {
        return new ResetContext('worker-1', 1);
    }

    private static function noop(): CallbackResetter
    {
        return new CallbackResetter(static function (): void {
        });
    }

    private static function failing(Throwable $failure): CallbackResetter
    {
        return new CallbackResetter(static fn () => throw $failure);
    }

    /**
     * @param list<string> $calls
     */
    private static function recorder(array &$calls, string $label): CallbackResetter
    {
        return new CallbackResetter(static function () use (&$calls, $label): void {
            $calls[] = $label;
        });
    }

    /**
     * @return list<string>
     */
    private function namesRun(): array
    {
        return self::names($this->registry->resetAll(self::context())->results);
    }

    /**
     * @param list<ResetResult> $results
     *
     * @return list<string>
     */
    private static function names(array $results): array
    {
        return array_map(static fn (ResetResult $result): string => $result->name, $results);
    }
}
