<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Type;

use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Attribute\AsSort;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\SortInterface;

#[AsSort(key: 'newest', label: 'sylius.ui.newest_first', translationDomain: 'messages', priority: 90)]
final class NewestSort implements SortInterface
{
    public function buildSort(SearchCriteria $criteria): array
    {
        return [['created_at' => 'desc'], ['id' => 'desc']];
    }
}
