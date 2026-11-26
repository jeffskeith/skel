<?php

declare(strict_types=1);

use Phinx\Config\Config;

return static function (string $environment, string $database, PDO $connection): Config {
    return new Config([
        'paths' => ['migrations' => dirname(__DIR__) . '/db/migrations'],
        'version_order' => Config::VERSION_ORDER_CREATION_TIME,
        'environments' => [
            $environment => [
                'adapter' => 'mysql',
                'name' => $database,
                'connection' => $connection,
                'migration_table' => 'phinxlog',
            ],
        ],
    ]);
};
