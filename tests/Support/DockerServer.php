<?php

declare(strict_types=1);

namespace PHPWorkerGuard\TestSupport;

use CurlHandle;
use RuntimeException;

/**
 * A real server in a Docker container based on the FrankenPHP image, with this repository mounted read-only at /repo.
 */
final readonly class DockerServer
{
    private function __construct(private string $container, private string $url)
    {
    }

    /**
     * Starts a container and waits until it answers on the given path. The server must listen on port 80.
     *
     * @param array<string, string> $environment
     * @param list<string>          $command     Replaces the image's own command when not empty.
     * @param string|null           $image       Uses the FrankenPHP image when null.
     */
    public static function start(string $path, array $environment, array $command = [], ?string $image = null): self
    {
        $variables = [];

        foreach ($environment as $name => $value) {
            $variables[] = "--env=$name=$value";
        }

        $container = self::docker(
            'run',
            '--detach',
            '--publish=127.0.0.1::80',
            '--volume=' . dirname(__DIR__, 2) . ':/repo:ro',
            ...$variables,
            ...[$image ?? self::baseImage()],
            ...$command,
        );
        $server = new self($container, 'http://' . self::docker('port', $container, '80/tcp') . $path);

        for ($attempt = 0; $attempt < 100; $attempt++) {
            $handle = $server->handle([]);
            curl_exec($handle);

            if (curl_getinfo($handle, CURLINFO_RESPONSE_CODE) === 200) {
                return $server;
            }

            if (self::docker('inspect', '--format={{.State.Running}}', $container) !== 'true') {
                break;
            }

            usleep(100_000);
        }

        $logs = $server->logs();
        $server->stop();

        throw new RuntimeException('The server did not start: ' . $logs);
    }

    /**
     * Builds an image on top of the FrankenPHP image, passed as the build argument BASE, and returns its ID.
     * Docker reuses the result of earlier builds.
     */
    public static function build(string $dockerfile): string
    {
        return self::docker(
            'build',
            '--quiet',
            '--build-arg=BASE=' . self::baseImage(),
            '--file=' . $dockerfile,
            dirname($dockerfile),
        );
    }

    public static function isAvailable(): bool
    {
        exec('docker info 2>/dev/null', $output, $status);

        return $status === 0;
    }

    public function logs(): string
    {
        return (string) shell_exec('docker logs ' . escapeshellarg($this->container) . ' 2>&1');
    }

    /**
     * Returns the content of a file inside the container.
     */
    public function read(string $path): string
    {
        return (string) shell_exec(
            'docker exec ' . escapeshellarg($this->container) . ' cat ' . escapeshellarg($path) . ' 2>&1',
        );
    }

    public function stop(): void
    {
        self::docker('rm', '--force', $this->container);
    }

    /**
     * @param array<string, string|int> $query
     */
    public function get(array $query = []): Response
    {
        return $this->getConcurrently([$query])[0];
    }

    /**
     * Sends all requests at the same time.
     *
     * @param list<array<string, string|int>> $queries
     *
     * @return list<Response>
     */
    public function getConcurrently(array $queries): array
    {
        $multi = curl_multi_init();
        $handles = array_map($this->handle(...), $queries);

        foreach ($handles as $handle) {
            curl_multi_add_handle($multi, $handle);
        }

        do {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi, 0.1);
        } while ($running > 0);

        return array_map(static fn (CurlHandle $handle): Response => new Response(
            curl_getinfo($handle, CURLINFO_RESPONSE_CODE),
            (string) curl_multi_getcontent($handle),
            curl_getinfo($handle, CURLINFO_TOTAL_TIME),
        ), $handles);
    }

    /**
     * @param array<string, string|int> $query
     */
    private function handle(array $query): CurlHandle
    {
        $handle = curl_init($this->url . '?' . http_build_query($query));

        if ($handle === false) {
            throw new RuntimeException('Cannot create a request.');
        }

        curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);

        return $handle;
    }

    private static function baseImage(): string
    {
        $image = getenv('FRANKENPHP_IMAGE');

        return is_string($image) && $image !== '' ? $image : 'dunglas/frankenphp:1-php8.2';
    }

    private static function docker(string ...$arguments): string
    {
        exec('docker ' . implode(' ', array_map(escapeshellarg(...), $arguments)) . ' 2>&1', $output, $status);

        if ($status !== 0) {
            throw new RuntimeException('Docker failed: ' . implode("\n", $output));
        }

        return trim($output[0] ?? '');
    }
}
