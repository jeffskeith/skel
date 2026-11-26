<?php

declare(strict_types=1);

use App\Config\Settings;

$root = dirname(__DIR__);

if (!is_file($root . '/vendor/autoload.php')) {
    fwrite(STDERR, "Run composer install before starting the server.\n");
    exit(1);
}

require $root . '/vendor/autoload.php';

try {
    $settings = Settings::load($root);
} catch (Throwable) {
    fwrite(STDERR, "Could not load configuration. Check the syntax of .env.\n");
    exit(1);
}

try {
    $port = $settings->port('PORT', 8080);
} catch (InvalidArgumentException $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
}

$host = $settings->get('HOST', '127.0.0.1');
if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
    $host = "[{$host}]";
} elseif (filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
    fwrite(STDERR, "HOST must be a hostname or IP address.\n");
    exit(1);
}

echo "{$host}:{$port}\n";
