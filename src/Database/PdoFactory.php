<?php

declare(strict_types=1);

namespace App\Database;

use App\Config\Settings;
use InvalidArgumentException;
use PDO;

final class PdoFactory
{
    public static function create(Settings $settings): PDO
    {
        $host = $settings->get('DB_HOST', '127.0.0.1');
        $port = $settings->port('DB_PORT', 3306);
        $database = $settings->get('DB_NAME');
        $user = $settings->get('DB_USER');
        $password = $settings->get('DB_PASS');

        if ($host === '' || $database === '' || $user === '' || $password === '') {
            throw new InvalidArgumentException('Configure DB_HOST, DB_NAME, DB_USER, and DB_PASS before using MySQL.');
        }

        if (strpbrk($host . $database, ";\0") !== false) {
            throw new InvalidArgumentException('DB_HOST or DB_NAME contains an invalid character.');
        }

        return new PDO("mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4", $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
}
