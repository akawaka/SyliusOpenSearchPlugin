<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlockInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use Sylius\Component\Taxonomy\Model\TaxonInterface;

/** What a facet type knows when it prepares the display of a block. */
final class FacetViewContext
{
    /**
     * @param array<string, mixed> $facet  the parsed result of the facet, as returned by FacetTypeInterface::parse()
     * @param array<string, mixed> $query  the current query string
     * @param ?TaxonInterface      $scope  the taxon of a category page, null on the search page
     */
    public function __construct(
        public readonly FacetBlockInterface $block,
        public readonly array $facet,
        public readonly SearchCriteria $criteria,
        public readonly array $query,
        public readonly ?TaxonInterface $scope,
        public readonly string $localeCode,
    ) {
    }
}
