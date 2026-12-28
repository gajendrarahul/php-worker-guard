<?php

declare(strict_types=1);

namespace PHPWorkerGuard\LaravelOctane\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Foundation\Application;
use PHPWorkerGuard\Configuration\WorkerGuardConfig;
use PHPWorkerGuard\DTO\MemoryMetric;
use PHPWorkerGuard\Memory\Providers\LinuxRssReader;
use PHPWorkerGuard\WorkerGuard;
use Throwable;

/**
 * Checks the configuration before workers use it.
 *
 * It runs in its own process, so it cannot see the memory or requests of running workers.
 */
final class DiagnoseCommand extends Command
{
    /** @var string */
    protected $signature = 'worker-guard:diagnose';

    /** @var string */
    protected $description = 'Check the worker guard configuration and list its resetters';

    /**
     * Creates the guard as a worker would, and reports settings and problems.
     *
     * @return int Failure when workers could not start with this configuration.
     */
    public function handle(Application $app): int
    {
        try {
            $guard = $app->make(WorkerGuard::class);
        } catch (Throwable $exception) {
            $this->components->error('Octane workers cannot start: ' . $exception->getMessage());

            return self::FAILURE;
        }

        $config = $guard->context()->config;
        $names = $guard->resetters()->names();

        $this->components->twoColumnDetail('Guard', $this->state($config->enabled));
        $this->components->twoColumnDetail('Memory monitoring', $this->state($config->monitoringEnabled));
        $this->components->twoColumnDetail('Analyzed metric', $config->memoryMetric->value);
        $this->components->twoColumnDetail('Requests remembered', (string) $config->sampleSize);
        $this->components->twoColumnDetail(
            'Request warning / critical',
            $this->mebibytes($config->warningThresholdBytes) . ' / ' . $this->mebibytes($config->criticalThresholdBytes),
        );
        $this->components->twoColumnDetail('Growth warning', $this->mebibytes($config->growthThresholdBytes));
        $this->components->twoColumnDetail(
            'Smallest steady leak found',
            sprintf('about %.1f KiB per request', $config->growthThresholdBytes / (0.75 * $config->sampleSize) / 1024),
        );
        $this->components->twoColumnDetail('Resetters', $this->state($config->resettersEnabled));

        foreach ($names as $position => $name) {
            $this->components->twoColumnDetail('  ' . ($position + 1) . '. ' . $name);
        }

        foreach ($this->warnings($config, $names) as $warning) {
            $this->components->warn($warning);
        }

        return self::SUCCESS;
    }

    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    private function warnings(WorkerGuardConfig $config, array $names): array
    {
        $warnings = [];

        if (!$config->enabled || !$config->resettersEnabled) {
            $warnings[] = 'Resetters do not run, so application state can reach the next request.';
        } elseif ($names === []) {
            $warnings[] = 'No resetters are registered. Only Laravel\'s own services are reset, by Octane.';
        }

        if ($config->stopOnResetterFailure) {
            $warnings[] = 'After a resetter fails, the remaining ones are skipped and their state is kept.';
        }

        if ($config->memoryMetric === MemoryMetric::Rss && (new LinuxRssReader())->bytes() === null) {
            $warnings[] = 'RSS cannot be read on this system, so leaks will not be detected.';
        }

        return $warnings;
    }

    private function state(bool $on): string
    {
        return $on ? 'on' : 'off';
    }

    private function mebibytes(int $bytes): string
    {
        return sprintf('%.1f MiB', $bytes / 1024 / 1024);
    }
}
