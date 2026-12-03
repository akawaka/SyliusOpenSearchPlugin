<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Type;

use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Attribute\AsSort;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\SortInterface;

#[AsSort(key: 'name_asc', label: 'sylius.ui.from_a_to_z', translationDomain: 'messages', priority: 80)]
final class NameAscSort implements SortInterface
{
    public function buildSort(SearchCriteria $criteria): array
    {
        return [['name.raw' => 'asc'], ['id' => 'asc']];
    }
}
