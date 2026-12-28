<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;

require_once __DIR__ . '/../app/UnsafeState.php';
require_once __DIR__ . '/../app/UnsafeStateResetter.php';

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__ . '/../routes/web.php')
    ->withMiddleware()
    ->withExceptions()
    ->create();
