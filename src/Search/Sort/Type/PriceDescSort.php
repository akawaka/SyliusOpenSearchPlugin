<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Type;

use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Attribute\AsSort;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\SortInterface;

#[AsSort(key: 'price_desc', label: 'sylius.ui.most_expensive_first', translationDomain: 'messages', priority: 50)]
final class PriceDescSort implements SortInterface
{
    public function buildSort(SearchCriteria $criteria): array
    {
        return [['price' => ['order' => 'desc', 'missing' => '_last']], ['id' => 'asc']];
    }
}
