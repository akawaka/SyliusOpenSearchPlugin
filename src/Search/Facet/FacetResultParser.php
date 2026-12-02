<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Facet;

/** Turns the aggregations of an OpenSearch response into plain arrays (see {@see \AKAWAKA\SyliusOpenSearchPlugin\Search\SearchResult}). */
final class FacetResultParser
{
    public function __construct(private readonly FacetTypeRegistry $facetTypes)
    {
    }

    /**
     * @param array<int, FacetDefinition> $facets
     * @param array<string, mixed>        $aggregations
     *
     * @return array<string, array<string, mixed>>
     */
    public function parse(array $facets, array $aggregations): array
    {
        $parsed = [];
        foreach ($facets as $facet) {
            $aggregation = $aggregations['facet_' . $facet->key] ?? [];
            $parsed[$facet->key] = $this->facetTypes->get($facet->type)->parse(is_array($aggregation) ? $aggregation : []);
        }

        return $parsed;
    }
}
