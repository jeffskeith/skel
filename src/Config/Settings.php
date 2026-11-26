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
    private function __construct(private RepositoryInterface $environment, private string $mode)
    {
    }

    public static function load(string $root, ?string $mode = null): self
    {
        $environment = self::repository();
        $mode ??= $environment->get('APP_ENV');

        if ($mode !== 'testing') {
            Dotenv::create($environment, $root)->safeLoad();
            $mode ??= $environment->get('APP_ENV') ?? 'production';
        }

        if ($mode === 'testing') {
            $environment = self::repository();
            Dotenv::create($environment, $root, '.env.test')->safeLoad();
        }

        return new self($environment, $mode);
    }

    private static function repository(): RepositoryInterface
    {
        return RepositoryBuilder::createWithNoAdapters()
            ->addReader(PutenvAdapter::class)
            ->addReader(EnvConstAdapter::class)
            ->addReader(ServerConstAdapter::class)
            ->addAdapter(ArrayAdapter::class)
            ->immutable()
            ->make();
    }

    public function get(string $name, string $default = ''): string
    {
        return $name === 'APP_ENV' ? $this->mode : ($this->environment->get($name) ?? $default);
    }

    public function isDevelopment(): bool
    {
        return $this->mode === 'development';
    }

    public function isTesting(): bool
    {
        return $this->mode === 'testing';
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
