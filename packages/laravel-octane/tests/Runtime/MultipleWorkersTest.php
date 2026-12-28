<?php

declare(strict_types=1);

namespace PHPWorkerGuard\LaravelOctane\Tests\Runtime;

/**
 * Four workers under concurrent requests.
 */
final class MultipleWorkersTest extends OctaneTestCase
{
    private const WORKERS = 4;

    protected static function workers(): int
    {
        return self::WORKERS;
    }

    public function testWorkersHaveTheirOwnGuardAndUsersNeverMix(): void
    {
        $queries = [];

        for ($i = 0; $i < 120; $i++) {
            $queries[] = $i % 2 === 0 ? ['user' => "user-$i", 'sleep' => 10] : ['sleep' => 10];
        }

        $numbers = [];
        $processes = [];

        foreach (self::server()->getConcurrently($queries) as $i => $response) {
            self::assertSame($i % 2 === 0 ? "user-$i" : null, $response->value('user'));
            $numbers[$response->string('worker')][] = $response->int('request');
            $processes[$response->int('pid')] = true;
        }

        self::assertCount(self::WORKERS, $numbers);
        self::assertCount(1, $processes);

        foreach ($numbers as $served) {
            sort($served);
            self::assertSame(range($served[0], $served[0] + count($served) - 1), $served);
        }
    }
}
