<?php

declare(strict_types=1);

use App\UnsafeStateResetter;

return [
    'monitoring' => ['sample_size' => 8, 'growth_threshold' => 512 * 1024],
    'resetters' => ['register' => ['state' => UnsafeStateResetter::class]],
];
