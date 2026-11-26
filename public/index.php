<?php

declare(strict_types=1);

use App\AppFactory;

ini_set('display_errors', '0');

try {
    require dirname(__DIR__) . '/vendor/autoload.php';
    AppFactory::create()->run();
} catch (Throwable $exception) {
    error_log('Application could not serve the request (' . get_debug_type($exception) . ').');
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo 'Internal Server Error';
}
