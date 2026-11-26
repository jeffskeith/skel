<?php

declare(strict_types=1);

namespace App\Ui;

final readonly class TableQuery
{
    private function __construct(
        public string $search,
        public array $filters,
        public string $sort,
        public string $direction,
        public int $page,
    ) {
    }

    /**
     * @param non-empty-list<string> $sortable Columns, with the default first.
     * @param array<string, list<string>> $allowedFilters Use names other than q, sort, dir and page.
     */
    public static function fromQuery(array $query, array $sortable, array $allowedFilters = []): self
    {
        $search = $query['q'] ?? '';
        $search = is_string($search) && mb_check_encoding($search, 'UTF-8') ? mb_substr(trim($search), 0, 100) : '';
        $filters = [];
        foreach ($allowedFilters as $name => $values) {
            $value = $query[$name] ?? '';
            $filters[$name] = in_array($value, $values, true) ? $value : '';
        }

        $sort = $query['sort'] ?? '';
        $page = filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return new self(
            $search,
            $filters,
            in_array($sort, $sortable, true) ? $sort : $sortable[0],
            ($query['dir'] ?? '') === 'desc' ? 'desc' : 'asc',
            $page === false ? 1 : $page,
        );
    }

    public function url(string $path, array $changes = []): string
    {
        $parameters = array_replace(
            ['q' => $this->search, ...$this->filters, 'sort' => $this->sort, 'dir' => $this->direction, 'page' => $this->page],
            $changes,
        );
        $parameters = array_filter($parameters, static fn ($value): bool => $value !== '' && $value !== null);

        return $path . '?' . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
    }

    public function sortUrl(string $path, string $column): string
    {
        return $this->url($path, [
            'sort' => $column,
            'dir' => $this->sort === $column && $this->direction === 'asc' ? 'desc' : 'asc',
            'page' => 1,
        ]);
    }

    public function paginate(int $total, int $perPage): Page
    {
        return new Page($total, $perPage, $this->page);
    }
}
