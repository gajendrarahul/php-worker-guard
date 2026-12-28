<?php

declare(strict_types=1);

namespace PHPWorkerGuard\Contracts;

use PHPWorkerGuard\DTO\ResetContext;
use Throwable;

/**
 * Clears one piece of application state between requests.
 */
interface StateResetter
{
    /**
     * Clears the state this resetter owns.
     *
     * It runs after every request, including failed ones, so it must be safe to call when there is nothing to clear.
     *
     * @throws Throwable When the state could not be cleared. The registry records the failure.
     */
    public function reset(ResetContext $context): void;
}
