<?php

declare(strict_types=1);

namespace PHPWorkerGuard\LaravelOctane\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use PHPWorkerGuard\LaravelOctane\Tests\Fixtures\RecordingResetter;

final class DiagnoseCommandTest extends TestCase
{
    public function testShowsSettingsAndResettersInOrder(): void
    {
        config()->set('worker-guard.resetters.register', [
            'tenant' => RecordingResetter::class,
            'cart' => ['class' => RecordingResetter::class, 'priority' => 5],
        ]);

        [$status, $output] = $this->diagnose();

        self::assertSame(0, $status);
        self::assertMatchesRegularExpression('/1\. cart.*2\. tenant/s', $output);
        self::assertStringContainsString('10.0 MiB / 50.0 MiB', $output);
        self::assertStringContainsString('about 819.2 KiB per request', $output);
        self::assertStringNotContainsString('WARN', $output);
    }

    public function testWarnsWhenNothingIsRegistered(): void
    {
        [$status, $output] = $this->diagnose();

        self::assertSame(0, $status);
        self::assertStringContainsString('No resetters are registered.', $output);
    }

    public function testWarnsWhenResettersDoNotRun(): void
    {
        config()->set('worker-guard.enabled', false);

        self::assertStringContainsString('Resetters do not run', $this->diagnose()[1]);
    }

    public function testFailsWhenWorkersCouldNotStart(): void
    {
        config()->set('worker-guard.monitoring.sample_size', 1);

        [$status, $output] = $this->diagnose();

        self::assertSame(1, $status);
        self::assertStringContainsString('Octane workers cannot start', $output);
    }

    /**
     * @return array{int, string}
     */
    private function diagnose(): array
    {
        $status = Artisan::call('worker-guard:diagnose');

        return [$status, (string) preg_replace('/ *\n */', "\n", Artisan::output())];
    }
}
