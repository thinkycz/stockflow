<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

\define('LARAVEL_START', \microtime(true));

// Let the scheduler and workers prove readiness before accepting HTTP traffic.
if (\is_file(__DIR__ . '/../storage/framework/stockflow-deploying')) {
    \http_response_code(503);
    \header('Retry-After: 60');
    \header('Cache-Control: no-store');
    exit('Deployment in progress.');
}

// Determine if the application is in maintenance mode...
if (\file_exists($maintenance = __DIR__ . '/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__ . '/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__ . '/../bootstrap/app.php';

$app->handleRequest(Request::capture());
