<?php

declare(strict_types=1);

namespace App\Ui;

final class Form
{
    private array $errors = [];

    public function __construct(private readonly array $input)
    {
    }

    public function value(string $field): string
    {
        $value = $this->input[$field] ?? '';

        return is_string($value) && mb_check_encoding($value, 'UTF-8') ? trim($value) : '';
    }

    public function requiredText(string $field, int $maxLength): void
    {
        $value = $this->value($field);
        if ($value === '') {
            $this->errors[$field] = 'Enter a value.';
        } elseif (mb_strlen($value) > $maxLength) {
            $this->errors[$field] = "This field has a {$maxLength}-character limit.";
        }
    }

    /** @param list<string> $options */
    public function choice(string $field, array $options): void
    {
        if (!in_array($this->value($field), $options, true)) {
            $this->errors[$field] = 'Choose an available option.';
        }
    }

    public function errors(): array
    {
        return $this->errors;
    }
}
