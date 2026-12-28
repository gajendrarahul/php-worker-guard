<?php

declare(strict_types=1);

return [

    /*
     * Turns everything off when false, including the resetters.
     */
    'enabled' => env('WORKER_GUARD_ENABLED', true),

    /*
     * Memory readings and leak detection. All sizes are in bytes.
     */
    'monitoring' => [
        'enabled' => true,

        // The metric to analyze: "used", "allocated" or "rss" (Linux only, whole process).
        'memory_metric' => 'used',

        // How many requests each worker remembers. Detection covers this many requests.
        'sample_size' => 50,

        // Memory one request may need before it is reported.
        'warning_threshold' => 10 * 1024 * 1024,
        'critical_threshold' => 50 * 1024 * 1024,

        // Growth that continues through the whole history before it is reported.
        'growth_threshold' => 30 * 1024 * 1024,

        // How many requests in a row must keep memory before this is noted.
        'consecutive_samples' => 5,
    ],

    'resetters' => [
        'enabled' => true,

        // Skipping resetters after a failure can leave state from one request visible to the next.
        'stop_on_failure' => false,

        /*
         * Your own resetters, by name. Higher priorities run first. Octane already resets
         * Laravel's own services, so list only state that Octane does not know about.
         *
         * 'current-tenant' => App\Support\TenantResetter::class,
         * 'cart' => ['class' => App\Support\CartResetter::class, 'priority' => 100],
         */
        'register' => [],
    ],

    /*
     * Collect reference cycles after every request. This can be slow.
     */
    'garbage_collection' => [
        'enabled' => false,
    ],

    'logging' => [
        'enabled' => true,

        // A channel from config/logging.php, or null for the default channel.
        'channel' => null,

        // Also log requests without problems, at debug level.
        'healthy_requests' => false,
    ],

];
