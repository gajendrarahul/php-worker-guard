<?php

declare(strict_types=1);

namespace PHPWorkerGuard\LaravelOctane\Tests\Runtime;

/**
 * One worker, so consecutive requests always reach the same one.
 */
final class SingleWorkerTest extends OctaneTestCase
{
    public function testStateIsClearedExactlyOncePerRequest(): void
    {
        $first = self::get(['user' => 'alice']);
        $second = self::get();

        self::assertSame('alice', $first->value('user'));
        self::assertNull($second->value('user'));
        self::assertSame($first->string('worker'), $second->string('worker'));
        self::assertSame($first->int('request') + 1, $second->int('request'));
        self::assertSame($first->int('resets') + 1, $second->int('resets'));
        self::assertSame($first->int('request'), $second->int('previous.request_number'));
        self::assertSame([], $second->value('previous.guard_failures'));
        self::assertGreaterThan(0, $second->int('previous.memory.after_cleanup.used_bytes'));
    }

    public function testOctaneStillResetsLaravel(): void
    {
        self::get();

        self::assertNull(self::get()->value('marker'));
    }

    public function testServerErrorIsReportedAndCleanedUp(): void
    {
        $failed = self::get(['user' => 'alice', 'end' => 'throw']);
        $next = self::get();

        self::assertSame(500, $failed->status);
        self::assertStringNotContainsString('RuntimeException', $failed->body);
        self::assertSame('RuntimeException', $next->string('previous.application_exception'));
        self::assertNull($next->value('user'));
    }

    public function testMissingPageIsNotAFailure(): void
    {
        self::assertSame(404, self::get(['user' => 'alice', 'end' => 'missing'])->status);
        $next = self::get();

        self::assertNull($next->value('previous.application_exception'));
        self::assertNull($next->value('user'));
    }

    public function testErrorAfterTheResponseIsReportedAndCleanedUp(): void
    {
        $before = self::get();
        $failed = self::get(['user' => 'alice', 'end' => 'fail_after_response']);
        $next = self::get();

        self::assertSame(200, $failed->status);
        self::assertSame('LogicException', $next->string('previous.application_exception'));
        self::assertSame($before->string('worker'), $next->string('worker'));
        self::assertSame($before->int('resets') + 2, $next->int('resets'));
        self::assertNull($next->value('user'));
    }

    public function testExitReplacesTheWorkerSoNoStateSurvives(): void
    {
        $before = self::get();
        self::get(['user' => 'alice', 'end' => 'exit']);
        $next = self::get();

        self::assertNotSame($before->string('worker'), $next->string('worker'));
        self::assertSame(1, $next->int('request'));
        self::assertNull($next->value('user'));
    }

    public function testFailedResetterIsReportedAndLogged(): void
    {
        self::get(['fail_reset' => 1]);
        $next = self::get();

        self::assertSame('reset failed', $next->string('previous.resetters.executed.0.failure_message'));
        self::assertMatchesRegularExpression(
            '/production\.ERROR: Worker .* 1 resetter failure\(s\)/',
            self::server()->read('/tmp/app/storage/logs/laravel.log'),
        );
    }

    public function testDetectsARealLeak(): void
    {
        self::get(['end' => 'exit']);

        for ($request = 1; $request <= 14; $request++) {
            self::get(['hold' => 256]);
        }

        $response = self::get();

        self::assertSame('warning', $response->string('previous.severity'));
        self::assertContains('sustained_growth', (array) $response->value('previous.analysis.patterns'));
    }

    public function testDiagnoseCommandRunsInTheApplication(): void
    {
        self::assertMatchesRegularExpression('/1\. state/', self::server()->logs());
    }
}
