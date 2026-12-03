<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Sort;

use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;

/** A way to order the products. Tag the class with #[AsSort] to register it. */
interface SortInterface
{
    /**
     * The "sort" clause of the OpenSearch request. End with a unique field (`id`) so that the
     * pagination is stable.
     *
     * @return array<int, array<string, mixed>|string>
     */
    public function buildSort(SearchCriteria $criteria): array;
}
