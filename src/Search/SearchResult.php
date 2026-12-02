<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search;

final class SearchResult
{
    /**
     * @param array<int, int>                $productIds matching product ids of the requested page, best match first
     * @param array<string, array<string, mixed>> $facets     computed facets by facet key:
     *                                                        taxon: {values: {code: count}},
     *                                                        price: {min: ?int, max: ?int},
     *                                                        stock: {count: int},
     *                                                        option / attribute: {values: list<{value, label, count}>}
     */
    public function __construct(
        public readonly array $productIds,
        public readonly int $total,
        public readonly int $page,
        public readonly int $perPage,
        public readonly array $facets = [],
    ) {
    }

    public function getPageCount(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }
}
