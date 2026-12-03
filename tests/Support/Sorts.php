<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Support;

use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\SortRegistry;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Type\NameAscSort;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Type\NameDescSort;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Type\NewestSort;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Type\PositionSort;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Type\PriceAscSort;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Type\PriceDescSort;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Type\RelevanceSort;

/** The built-in sorts, for tests that do not build the container. */
final class Sorts
{
    /** @param array<int, object> $extra additional sorts */
    public static function registry(array $extra = []): SortRegistry
    {
        return new SortRegistry([
            new RelevanceSort(),
            new PositionSort(),
            new NewestSort(),
            new NameAscSort(),
            new NameDescSort(),
            new PriceAscSort(),
            new PriceDescSort(),
            ...$extra,
        ]);
    }
}
