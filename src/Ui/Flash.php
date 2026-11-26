<?php

declare(strict_types=1);

namespace App\Ui;

use App\Http\Session;

final readonly class Flash
{
    private const KEY = 'skel.flash';

    public function __construct(private Session $session)
    {
    }

    public function add(string $type, string $message): void
    {
        $messages = $this->session->get(self::KEY, []);
        $messages[] = ['type' => $type, 'message' => $message];
        $this->session->set(self::KEY, $messages);
    }

    public function consume(): array
    {
        return $this->session->pull(self::KEY, []);
    }
}
