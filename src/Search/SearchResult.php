<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search;

final class SearchResult
{
    /**
     * @param array<int, int>    $productIds   matching product ids of the requested page, best match first
     * @param array<string, int> $taxonFacets  number of matching products per taxon code
     */
    public function __construct(
        public readonly array $productIds,
        public readonly int $total,
        public readonly int $page,
        public readonly int $perPage,
        public readonly array $taxonFacets = [],
    ) {
    }

    public function getPageCount(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }
}
