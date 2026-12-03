<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Search\Sort;

use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Attribute\AsSort;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\SortInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\SortRegistry;
use PHPUnit\Framework\TestCase;
use Tests\AKAWAKA\SyliusOpenSearchPlugin\Support\Sorts;

final class SortRegistryTest extends TestCase
{
    public function test_menus_depend_on_the_page(): void
    {
        $registry = Sorts::registry();

        self::assertSame(['relevance', 'newest', 'name_asc', 'name_desc', 'price_asc', 'price_desc'], array_column($registry->getMenu(null), 'key'));
        self::assertSame(['position', 'newest', 'name_asc', 'name_desc', 'price_asc', 'price_desc'], array_column($registry->getMenu('mugs'), 'key'));
    }

    public function test_resolve_falls_back_to_the_default_sort_of_the_page(): void
    {
        $registry = Sorts::registry();

        self::assertSame('price_asc', $registry->resolve('price_asc', null));
        self::assertSame('relevance', $registry->resolve('hack', null));
        self::assertSame('relevance', $registry->resolve('position', null));
        self::assertSame('position', $registry->resolve('relevance', 'mugs'));
        self::assertSame('position', $registry->resolve('hack', 'mugs'));
    }

    public function test_a_custom_sort_is_registered_by_its_attribute(): void
    {
        $registry = Sorts::registry([new RatingSort()]);

        self::assertTrue($registry->has('rating_desc'));
        self::assertSame('rating_desc', $registry->resolve('rating_desc', null));
        self::assertSame('rating_desc', $registry->getMenu(null)[0]['key']);
        self::assertSame([['rating' => 'desc'], ['id' => 'asc']], $registry->get('rating_desc')->buildSort(new SearchCriteria('WEB', 'en_US')));
    }

    public function test_a_key_has_a_single_owner(): void
    {
        $this->expectException(\LogicException::class);

        Sorts::registry([new RatingSort(), new RatingSort()])->has('x');
    }

    public function test_a_sort_needs_its_attribute(): void
    {
        $this->expectException(\LogicException::class);

        Sorts::registry([new class() implements SortInterface {
            public function buildSort(SearchCriteria $criteria): array
            {
                return [];
            }
        }])->has('x');
    }
}

#[AsSort(key: 'rating_desc', label: 'app.sort.rating_desc', priority: 200)]
final class RatingSort implements SortInterface
{
    public function buildSort(SearchCriteria $criteria): array
    {
        return [['rating' => 'desc'], ['id' => 'asc']];
    }
}
