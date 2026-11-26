<?php

declare(strict_types=1);

namespace App\Database;

use App\Config\Project;
use App\Config\Settings;
use InvalidArgumentException;
use PDO;

final class PdoFactory
{
    public const TEST_DATABASE = Project::TEST_DATABASE;

    public static function create(Settings $settings): PDO
    {
        $prefix = $settings->isTesting() ? 'TEST_DB_' : 'DB_';
        $host = $settings->get($prefix . 'HOST', '127.0.0.1');
        $port = $settings->port($prefix . 'PORT', 3306);
        $database = $settings->get($prefix . 'NAME');
        $user = $settings->get($prefix . 'USER');
        $password = $settings->get($prefix . 'PASS');

        if ($settings->isTesting() && $database !== self::TEST_DATABASE) {
            throw new InvalidArgumentException('TEST_DB_NAME must be ' . self::TEST_DATABASE . '.');
        }

        if ($host === '' || $database === '' || $user === '' || $password === '') {
            throw new InvalidArgumentException("Configure {$prefix}HOST, {$prefix}NAME, {$prefix}USER, and {$prefix}PASS before using MySQL.");
        }

        if (strpbrk($host . $database, ";\0") !== false) {
            throw new InvalidArgumentException("{$prefix}HOST or {$prefix}NAME contains an invalid character.");
        }

        return new PDO("mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4", $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
}
