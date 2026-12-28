<?php

declare(strict_types=1);

namespace PHPWorkerGuard\DTO;

use PHPWorkerGuard\Exceptions\InvalidValue;

/**
 * What a resetter is told about the request being cleaned up.
 *
 * It holds no request object, payload or exception, so resetters cannot retain one through it.
 */
final readonly class ResetContext
{
    /**
     * @param string $workerId          Identifies the worker instance, which is not always an operating-system process.
     * @param int    $requestNumber     Position of the request in its worker, starting at 1.
     * @param bool   $applicationFailed Whether the application ended the request with an exception.
     *
     * @throws InvalidValue When the worker ID is blank or the request number is below 1.
     */
    public function __construct(
        public string $workerId,
        public int $requestNumber,
        public bool $applicationFailed = false,
    ) {
        if (trim($workerId) === '') {
            throw InvalidValue::blank('workerId');
        }

        if ($requestNumber < 1) {
            throw InvalidValue::belowMinimum('requestNumber', 1, $requestNumber);
        }
    }
}
