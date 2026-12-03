<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Type;

use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Attribute\AsSort;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\SortInterface;

#[AsSort(key: 'price_asc', label: 'sylius.ui.cheapest_first', translationDomain: 'messages', priority: 60)]
final class PriceAscSort implements SortInterface
{
    public function buildSort(SearchCriteria $criteria): array
    {
        return [['price' => ['order' => 'asc', 'missing' => '_last']], ['id' => 'asc']];
    }
}
