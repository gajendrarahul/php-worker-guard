<?php

declare(strict_types=1);

namespace PHPWorkerGuard\DTO;

use PHPWorkerGuard\Exceptions\InvalidValue;

/**
 * Everything recorded about one finished request.
 *
 * It holds no request data, only measurements and outcomes.
 */
final readonly class RequestMemoryReport
{
    /**
     * @param string              $workerId                  Identifies the worker instance that served the request.
     * @param int                 $requestNumber             Position of the request in its worker, starting at 1.
     * @param MemorySample|null   $sample                    Memory readings, or null when monitoring is off or failed.
     * @param int                 $durationNanoseconds       Time the application took, without cleanup.
     * @param MemoryAnalysis|null $analysis                  Analysis made after the resetters ran, or null without one.
     * @param ResetReport         $resets                    Outcome of every resetter.
     * @param string|null         $applicationExceptionClass Class of the exception that ended the request, or null.
     * @param list<GuardFailure>  $guardFailures             Failures inside the guard itself.
     *
     * @throws InvalidValue When a string is blank, the request number is below 1 or the duration is negative.
     */
    public function __construct(
        public string $workerId,
        public int $requestNumber,
        public ?MemorySample $sample,
        public int $durationNanoseconds,
        public ?MemoryAnalysis $analysis,
        public ResetReport $resets,
        public ?string $applicationExceptionClass = null,
        public array $guardFailures = [],
    ) {
        if (trim($workerId) === '') {
            throw InvalidValue::blank('workerId');
        }

        if ($requestNumber < 1) {
            throw InvalidValue::belowMinimum('requestNumber', 1, $requestNumber);
        }

        if ($durationNanoseconds < 0) {
            throw InvalidValue::belowMinimum('durationNanoseconds', 0, $durationNanoseconds);
        }

        if ($applicationExceptionClass !== null && trim($applicationExceptionClass) === '') {
            throw InvalidValue::blank('applicationExceptionClass');
        }
    }

    /**
     * Whether the application ended the request with an exception.
     */
    public function applicationFailed(): bool
    {
        return $this->applicationExceptionClass !== null;
    }

    /**
     * Returns a copy with a different list of guard failures.
     *
     * @param list<GuardFailure> $guardFailures
     */
    public function withGuardFailures(array $guardFailures): self
    {
        return new self(
            $this->workerId,
            $this->requestNumber,
            $this->sample,
            $this->durationNanoseconds,
            $this->analysis,
            $this->resets,
            $this->applicationExceptionClass,
            $guardFailures,
        );
    }
}
