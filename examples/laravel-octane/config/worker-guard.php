<?php

declare(strict_types=1);

use App\Support\TenantResetter;

// Options that are left out keep their default. To get the full file, run:
// php artisan vendor:publish --tag=worker-guard-config
return [
    'resetters' => [
        'register' => [
            'current-tenant' => ['class' => TenantResetter::class, 'priority' => 100],
        ],
    ],
];
