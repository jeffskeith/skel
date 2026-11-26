<?php

declare(strict_types=1);

namespace App\Http;

final class Session
{
    public function __construct(private array &$values)
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->values[$key] = $value;
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key, $default);
        unset($this->values[$key]);

        return $value;
    }
}
