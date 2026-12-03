<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Type;

use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Attribute\AsSort;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\SortInterface;

#[AsSort(key: 'name_desc', label: 'sylius.ui.from_z_to_a', translationDomain: 'messages', priority: 70)]
final class NameDescSort implements SortInterface
{
    public function buildSort(SearchCriteria $criteria): array
    {
        return [['name.raw' => 'desc'], ['id' => 'asc']];
    }
}
