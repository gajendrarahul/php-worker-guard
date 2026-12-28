<?php

declare(strict_types=1);

namespace PHPWorkerGuard\LaravelOctane;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Log\LogManager;
use PHPWorkerGuard\Configuration\WorkerGuardConfig;
use PHPWorkerGuard\Contracts\DiagnosticReporter;
use PHPWorkerGuard\Contracts\StateResetter;
use PHPWorkerGuard\Exceptions\InvalidConfiguration;
use PHPWorkerGuard\LaravelOctane\Exceptions\InvalidResetter;
use PHPWorkerGuard\Reporting\LogReporter;
use PHPWorkerGuard\WorkerGuard;

/**
 * Builds the guard of one worker from Laravel's configuration.
 */
final readonly class WorkerGuardFactory
{
    /**
     * @param Application $app The worker's base application, not the copy Octane makes for a request.
     */
    public function __construct(private Application $app)
    {
    }

    /**
     * Creates the guard and registers the configured resetters.
     *
     * @throws InvalidConfiguration When the configuration has an unknown option or an unusable value.
     * @throws InvalidResetter      When a configured resetter is not a state resetter.
     */
    public function create(): WorkerGuard
    {
        $options = $this->options($this->app->make(Repository::class)->get('worker-guard', []), 'worker-guard');
        $resetters = $this->options($options['resetters'] ?? [], 'resetters');
        $registered = $this->options($resetters['register'] ?? [], 'resetters.register');
        $logging = $this->options($options['logging'] ?? [], 'logging');
        unset($options['logging'], $resetters['register']);

        $guard = WorkerGuard::create(
            WorkerGuardConfig::fromArray(['resetters' => $resetters] + $options),
            subscribers: [new LaravelEventForwarder($this->app->make(Dispatcher::class))],
            reporters: $this->reporters($logging),
        );

        foreach ($registered as $name => $definition) {
            $this->register($guard, (string) $name, $definition);
        }

        return $guard;
    }

    private function register(WorkerGuard $guard, string $name, mixed $definition): void
    {
        $option = 'resetters.register.' . $name;
        $definition = is_array($definition) ? $definition : ['class' => $definition];
        $class = $definition['class'] ?? null;
        $priority = $definition['priority'] ?? 0;

        foreach (array_keys($definition) as $key) {
            if ($key !== 'class' && $key !== 'priority') {
                throw InvalidConfiguration::unknownOption($option . '.' . $key);
            }
        }

        if (!is_string($class) || !is_subclass_of($class, StateResetter::class)) {
            throw InvalidResetter::configured($name, is_string($class) ? $class : get_debug_type($class));
        }

        if (!is_int($priority)) {
            throw InvalidConfiguration::wrongType($option . '.priority', 'int', $priority);
        }

        $guard->resetters()->register($name, $this->app->make($class), $priority);
    }

    /**
     * @param array<array-key, mixed> $logging
     *
     * @return list<DiagnosticReporter>
     */
    private function reporters(array $logging): array
    {
        $enabled = $logging['enabled'] ?? true;
        $channel = $logging['channel'] ?? null;
        $healthy = $logging['healthy_requests'] ?? false;

        foreach (array_keys($logging) as $key) {
            if (!in_array($key, ['enabled', 'channel', 'healthy_requests'], true)) {
                throw InvalidConfiguration::unknownOption('logging.' . $key);
            }
        }

        if (!is_bool($enabled)) {
            throw InvalidConfiguration::wrongType('logging.enabled', 'bool', $enabled);
        }

        if ($channel !== null && !is_string($channel)) {
            throw InvalidConfiguration::wrongType('logging.channel', 'string', $channel);
        }

        if (!is_bool($healthy)) {
            throw InvalidConfiguration::wrongType('logging.healthy_requests', 'bool', $healthy);
        }

        if (!$enabled) {
            return [];
        }

        $app = $this->app;

        return [new LogReporter(
            static function (string $level, string $message, array $context) use ($app, $channel, $healthy): void {
                if ($healthy || $level !== 'debug') {
                    // Octane points the log manager at the copy it made for the request, and has emptied
                    // that copy by now. Octane sets it again when the next request arrives.
                    $log = $app->make(LogManager::class);
                    $log->setApplication($app);
                    $log->channel($channel)->log($level, $message, $context);
                }
            },
        )];
    }

    /**
     * @return array<array-key, mixed>
     */
    private function options(mixed $value, string $option): array
    {
        return is_array($value) ? $value : throw InvalidConfiguration::wrongType($option, 'array', $value);
    }
}
