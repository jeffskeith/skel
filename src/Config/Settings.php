<?php

declare(strict_types=1);

namespace App\Config;

use Dotenv\Dotenv;
use Dotenv\Repository\Adapter\ArrayAdapter;
use Dotenv\Repository\Adapter\EnvConstAdapter;
use Dotenv\Repository\Adapter\PutenvAdapter;
use Dotenv\Repository\Adapter\ServerConstAdapter;
use Dotenv\Repository\RepositoryBuilder;
use Dotenv\Repository\RepositoryInterface;
use InvalidArgumentException;

final readonly class Settings
{
    private function __construct(private RepositoryInterface $environment)
    {
    }

    public static function load(string $root): self
    {
        $environment = RepositoryBuilder::createWithNoAdapters()
            ->addReader(PutenvAdapter::class)
            ->addReader(EnvConstAdapter::class)
            ->addReader(ServerConstAdapter::class)
            ->addAdapter(ArrayAdapter::class)
            ->immutable()
            ->make();

        Dotenv::create($environment, $root)->safeLoad();

        return new self($environment);
    }

    public function get(string $name, string $default = ''): string
    {
        return $this->environment->get($name) ?? $default;
    }

    public function isDevelopment(): bool
    {
        return $this->get('APP_ENV', 'production') === 'development';
    }

    public function port(string $name, int $default): int
    {
        $port = filter_var($this->get($name, (string) $default), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535],
        ]);

        if ($port === false) {
            throw new InvalidArgumentException("{$name} must be an integer from 1 to 65535.");
        }

        return $port;
    }
}
