<?php

declare(strict_types=1);

namespace PHPWorkerGuard\DTO;

/**
 * Memory behaviour an analyzer can detect.
 *
 * None of these proves a leak. Normal fluctuation is reported as no pattern at all.
 */
enum MemoryPattern: string
{
    /** One request used far more memory than expected. */
    case AbnormalRequestAllocation = 'abnormal_request_allocation';

    /** The analyzed metric kept rising across the sample window, by a significant amount. */
    case SustainedGrowth = 'sustained_growth';

    /** Several requests in a row each ended with more memory than they started with. */
    case RepeatedPositiveDeltas = 'repeated_positive_deltas';

    /** Memory reserved by PHP's allocator keeps growing across the sample window. */
    case PersistentAllocatedGrowth = 'persistent_allocated_growth';
}
