<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlockInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetDefinition;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use Sylius\Component\Taxonomy\Model\TaxonInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * A type of facet block. Tag the class with #[AsFacetType] to register it.
 *
 * Extend AbstractFacetType to only implement what the type needs, or AbstractTermsFacetType
 * for the common case of a list of the values of a keyword field.
 */
interface FacetTypeInterface
{
    /** What the visitor selected, read from the query string. It is available as SearchCriteria::$selections[type]. */
    public function readSelection(Request $request): mixed;

    /**
     * The filters the selection applies to the products, by filter key. Each facet counts its values with the
     * filters of the *other* facets, so its own selection never narrows its own counts (see getFilterKey()).
     *
     * @return array<string, array<string, mixed>>
     */
    public function buildFilters(SearchCriteria $criteria): array;

    /** The key of the filter owned by this facet (a key of buildFilters()). */
    public function getFilterKey(FacetDefinition $facet): string;

    /** What to compute for a block of this type. */
    public function createDefinition(string $key, FacetBlockInterface $block, ?TaxonInterface $scope): FacetDefinition;

    /**
     * The aggregations that count the values of the facet.
     *
     * @return array<string, mixed>
     */
    public function buildAggregation(FacetDefinition $facet): array;

    /**
     * Turns the response of the aggregation into plain arrays.
     *
     * @param array<string, mixed> $aggregation
     *
     * @return array<string, mixed>
     */
    public function parse(array $aggregation): array;

    /**
     * What the template displays, or null to hide the block. Keys: "title", and either "values" (list of
     * label, count, selected, query) for the default template or whatever the "template" key (a Twig
     * template path) expects.
     *
     * @return array<string, mixed>|null
     */
    public function buildView(FacetViewContext $context): ?array;
}
