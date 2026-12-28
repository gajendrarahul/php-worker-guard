<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Memory\Providers;

/**
 * Reads the resident memory of the current process from Linux's /proc.
 *
 * The figure covers the whole process. When worker threads share a process, it includes all of them.
 */
final readonly class LinuxRssReader
{
    /**
     * @param string $statusFile File to read. Only tests should need to change it.
     */
    public function __construct(private string $statusFile = '/proc/self/status')
    {
    }

    /**
     * Returns the resident memory in bytes, or null when it cannot be read, as on macOS and Windows.
     */
    public function bytes(): ?int
    {
        $status = $this->readStatus();

        if ($status === null || preg_match('/^VmRSS:\s+(\d+) kB$/m', $status, $matches) !== 1) {
            return null;
        }

        return (int) $matches[1] * 1024;
    }

    private function readStatus(): ?string
    {
        // A missing file or an open_basedir restriction is expected on some systems. The "@" operator
        // is not enough, because it still calls the application's own error handler.
        set_error_handler(static fn (): bool => true);

        try {
            $status = file_get_contents($this->statusFile);
        } finally {
            restore_error_handler();
        }

        return $status === false ? null : $status;
    }
}
