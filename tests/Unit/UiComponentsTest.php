<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Ui\Form;
use App\Ui\Page;
use App\Ui\TableQuery;
use PHPUnit\Framework\TestCase;

final class UiComponentsTest extends TestCase
{
    public function testTableQueryRejectsUnsupportedValuesAndMalformedParameters(): void
    {
        $query = TableQuery::fromQuery(
            ['q' => ['nested'], 'status' => 'unknown', 'sort' => 'actions', 'dir' => ['desc'], 'page' => -1],
            ['id', 'name', 'status'],
            ['status' => ['draft', 'ready']],
        );

        self::assertSame('', $query->search);
        self::assertSame(['status' => ''], $query->filters);
        self::assertSame('id', $query->sort);
        self::assertSame('asc', $query->direction);
        self::assertSame(1, $query->page);
    }

    public function testSortAndPageLinksPreserveSearchAndFilters(): void
    {
        $query = TableQuery::fromQuery(
            ['q' => ' A&B ', 'status' => 'ready', 'sort' => 'name', 'page' => 3],
            ['id', 'name', 'status'],
            ['status' => ['draft', 'ready']],
        );

        self::assertSame('/items?q=A%26B&status=ready&sort=name&dir=desc&page=1', $query->sortUrl('/items', 'name'));
        self::assertSame('/items?q=A%26B&status=ready&sort=id&dir=asc&page=1', $query->sortUrl('/items', 'id'));
        self::assertSame('/items?q=A%26B&status=ready&sort=name&dir=asc&page=4', $query->url('/items', ['page' => 4]));
    }

    public function testPaginationClampsAndHandlesZeroRows(): void
    {
        $page = new Page(12, 5, 99);
        self::assertSame([3, 3, 10, 11, 12], [$page->number, $page->last, $page->offset, $page->firstItem, $page->lastItem]);
        self::assertSame([1, 2, 3], $page->nearby());

        $empty = new Page(0, 5, 99);
        self::assertSame([1, 1, 0, 0, 0], [$empty->number, $empty->last, $empty->offset, $empty->firstItem, $empty->lastItem]);

        $large = new Page(PHP_INT_MAX, 1, PHP_INT_MAX);
        self::assertCount(3, $large->nearby());
        self::assertSame(PHP_INT_MAX, $large->lastItem);
    }

    public function testFormValidatesTextLengthAndAllowedValues(): void
    {
        $form = new Form(['name' => '  雨雲  ', 'status' => ['ready'], 'blank' => '   ']);
        $form->requiredText('name', 2);
        $form->choice('status', ['ready']);
        $form->requiredText('blank', 60);

        self::assertSame('雨雲', $form->value('name'));
        self::assertSame(['status' => 'Choose an available option.', 'blank' => 'Enter a value.'], $form->errors());

        $form->requiredText('name', 1);
        self::assertSame('This field has a 1-character limit.', $form->errors()['name']);
    }
}
