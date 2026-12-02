<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search;

use Pagerfanta\Pagerfanta;
use Sylius\Component\Core\Model\ProductInterface;

/** What a listing page (search or taxon) displays. */
final class Listing
{
    /**
     * @param array<int, ProductInterface>     $products
     * @param Pagerfanta<ProductInterface>     $paginator
     * @param array<int, array<string, mixed>> $facets    see {@see \AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetSidebarBuilder::buildViews()}
     * @param array<int, int>                  $limits
     */
    public function __construct(
        public readonly SearchCriteria $criteria,
        public readonly SearchResult $result,
        public readonly array $products,
        public readonly Pagerfanta $paginator,
        public readonly array $facets,
        public readonly array $limits,
    ) {
    }

    /** A visitor asking for a page that does not exist (a stale link) is sent to the last one. */
    public function isOutOfRange(): bool
    {
        return $this->result->total > 0 && $this->criteria->page > $this->result->getPageCount();
    }
}
