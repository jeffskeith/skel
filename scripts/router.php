<?php

declare(strict_types=1);

$public = dirname(__DIR__) . '/public';
$path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0]);

if (preg_match('~^/(?:[\w-]+/)*[\w-][\w.-]*\.(?:css|js|map|avif|gif|ico|jpeg|jpg|png|svg|webp|woff2?)$~iD', $path)) {
    $file = realpath($public . $path);
    if ($file !== false && str_starts_with($file, $public . DIRECTORY_SEPARATOR) && is_file($file)) {
        return false;
    }
}

require $public . '/index.php';
