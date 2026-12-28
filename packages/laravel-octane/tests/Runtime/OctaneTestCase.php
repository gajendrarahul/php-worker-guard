<?php

declare(strict_types=1);

namespace PHPWorkerGuard\LaravelOctane\Tests\Runtime;

use PHPUnit\Framework\TestCase;
use PHPWorkerGuard\TestSupport\DockerServer;
use PHPWorkerGuard\TestSupport\Response;

/**
 * Starts a real Laravel application with "artisan octane:start" on FrankenPHP.
 */
abstract class OctaneTestCase extends TestCase
{
    private static ?DockerServer $server = null;

    public static function setUpBeforeClass(): void
    {
        if (!DockerServer::isAvailable()) {
            self::markTestSkipped('Docker is not available.');
        }

        self::$server = DockerServer::start('/state', [
            'WORKERS' => (string) static::workers(),
            'APP_ENV' => 'production',
            'APP_KEY' => 'base64:' . base64_encode(str_repeat('k', 32)),
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'LOG_CHANNEL' => 'single',
        ], ['sh', '/repo/packages/laravel-octane/tests/Fixtures/app/start.sh'], DockerServer::build(__DIR__ . '/../Fixtures/Dockerfile'));
    }

    public static function tearDownAfterClass(): void
    {
        self::$server?->stop();
        self::$server = null;
    }

    protected static function workers(): int
    {
        return 1;
    }

    protected static function server(): DockerServer
    {
        self::assertNotNull(self::$server);

        return self::$server;
    }

    /**
     * @param array<string, string|int> $query
     */
    protected static function get(array $query = []): Response
    {
        return self::server()->get($query);
    }
}
