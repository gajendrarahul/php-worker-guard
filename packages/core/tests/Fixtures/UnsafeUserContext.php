<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Tests\Fixtures;

/**
 * A deliberately unsafe service: it lives as long as the worker and remembers the last user it saw.
 */
final class UnsafeUserContext
{
    private ?string $user = null;

    /**
     * Handles a request. An anonymous request should see no user, but sees the previous one if nothing resets it.
     */
    public function handle(?string $authenticatedUser): string
    {
        $this->user = $authenticatedUser ?? $this->user;

        return 'Hello ' . ($this->user ?? 'guest');
    }

    public function forget(): void
    {
        $this->user = null;
    }
}
