<?php

declare(strict_types=1);

namespace App\Ui;

use InvalidArgumentException;

final readonly class Page
{
    public int $number;
    public int $last;
    public int $offset;
    public int $firstItem;
    public int $lastItem;

    public function __construct(public int $total, public int $limit, int $requested)
    {
        if ($total < 0 || $limit < 1) {
            throw new InvalidArgumentException('Pagination requires a nonnegative total and a positive page size.');
        }

        $this->last = $total === 0 ? 1 : intdiv($total - 1, $limit) + 1;
        $this->number = max(1, min($requested, $this->last));
        $this->offset = ($this->number - 1) * $limit;
        $this->firstItem = $total === 0 ? 0 : $this->offset + 1;
        $this->lastItem = $this->offset + min($total - $this->offset, $limit);
    }

    /** @return list<int> */
    public function nearby(): array
    {
        return range(max(1, $this->number - 2), $this->number + min(2, $this->last - $this->number));
    }
}
