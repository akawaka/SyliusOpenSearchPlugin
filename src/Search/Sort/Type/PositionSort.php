<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Type;

use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Attribute\AsSort;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\SortInterface;

#[AsSort(key: 'position', label: 'akawaka_sylius_open_search.sort.position', translationDomain: 'akawaka_sylius_open_search', search: false, priority: 100)]
final class PositionSort implements SortInterface
{
    public function buildSort(SearchCriteria $criteria): array
    {
        return [
            ['taxon_positions.position' => ['order' => 'asc', 'nested' => [
                'path' => 'taxon_positions',
                'filter' => ['term' => ['taxon_positions.taxon' => $criteria->taxonScope]],
            ], 'missing' => '_last']],
            ['created_at' => 'desc'],
            ['id' => 'desc'],
        ];
    }
}
