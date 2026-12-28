<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Unit\Memory;

use PHPUnit\Framework\Attributes\RequiresOperatingSystemFamily;
use PHPUnit\Framework\TestCase;
use PHPWorkerGuard\Memory\Providers\LinuxRssReader;

final class LinuxRssReaderTest extends TestCase
{
    public function testConvertsVmRssToBytes(): void
    {
        self::assertSame(
            21504 * 1024,
            (new LinuxRssReader(__DIR__ . '/../../Fixtures/proc-status.txt'))->bytes(),
        );
    }

    public function testReturnsNullWhenTheFileHasNoRss(): void
    {
        self::assertNull((new LinuxRssReader(__FILE__))->bytes());
    }

    public function testMissingFileReturnsNullWithoutReachingTheApplicationErrorHandler(): void
    {
        $calls = 0;
        set_error_handler(static function () use (&$calls): bool {
            $calls++;

            return true;
        });

        try {
            self::assertNull((new LinuxRssReader(__DIR__ . '/does-not-exist'))->bytes());
            self::assertSame(0, $calls);

            trigger_error('The original handler must be back in place.', E_USER_NOTICE);
            self::assertSame(1, $calls);
        } finally {
            restore_error_handler();
        }
    }

    #[RequiresOperatingSystemFamily('Linux')]
    public function testReadsTheRealProcess(): void
    {
        $bytes = (new LinuxRssReader())->bytes();

        self::assertNotNull($bytes);
        self::assertGreaterThan(1024 * 1024, $bytes);
    }
}
