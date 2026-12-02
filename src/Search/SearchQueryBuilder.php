<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search;

use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetDefinition;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetTypeRegistry;

/**
 * Translates {@see SearchCriteria} into an OpenSearch request body.
 *
 * Text matching tolerates typos (fuzziness) and partial words (edge n-grams on the name).
 * The facet selections (taxons, price, stock, options, attributes) are post filters: every facet
 * aggregation re-applies the selections of the *other* facets, so a facet keeps listing the values
 * that are still reachable from its own selection (multi-select behaviour).
 */
final class SearchQueryBuilder
{
    /**
     * @param array<string, float|int> $fields searched fields with their boost
     */
    public function __construct(
        private readonly array $fields,
        private readonly FacetTypeRegistry $facetTypes,
        private readonly string $fuzziness = 'AUTO',
        private readonly int $fuzzyPrefixLength = 1,
        private readonly int $fuzzyMaxExpansions = 50,
    ) {
    }

    /** @return array<string, mixed> */
    public function build(SearchCriteria $criteria): array
    {
        $body = [
            '_source' => false,
            'track_total_hits' => true,
            'from' => $criteria->getFrom(),
            'size' => $criteria->perPage,
            'query' => ['bool' => array_filter([
                'must' => '' === $criteria->query ? [['match_all' => new \stdClass()]] : [$this->buildTextQuery($criteria->query)],
                'filter' => $this->buildFilters($criteria),
            ])],
            'sort' => $this->buildSort($criteria),
        ];

        $selections = $this->buildSelections($criteria);
        if ([] !== $selections) {
            $body['post_filter'] = ['bool' => ['filter' => array_values($selections)]];
        }

        if ([] !== $criteria->facets) {
            $body['aggs'] = [];
            foreach ($criteria->facets as $facet) {
                $body['aggs']['facet_' . $facet->key] = $this->buildFacetAggregation($facet, $selections);
            }
        }

        return $body;
    }

    /** @return array<string, mixed> */
    private function buildTextQuery(string $text): array
    {
        $fields = [];
        foreach ($this->fields as $field => $boost) {
            $fields[] = sprintf('%s^%s', $field, $boost);
        }

        return ['bool' => [
            'should' => [
                ['multi_match' => [
                    'query' => $text,
                    'fields' => $fields,
                    'type' => 'best_fields',
                    'operator' => 'and',
                    'fuzziness' => $this->fuzziness,
                    'prefix_length' => $this->fuzzyPrefixLength,
                    'max_expansions' => $this->fuzzyMaxExpansions,
                ]],
                // Partially typed words ("cof" => "coffee mug").
                ['match' => ['name.autocomplete' => ['query' => $text, 'operator' => 'and', 'boost' => 2]]],
            ],
            'minimum_should_match' => 1,
        ]];
    }

    /** @return array<int, array<string, mixed>> */
    private function buildFilters(SearchCriteria $criteria): array
    {
        $filters = [['term' => ['enabled' => true]]];

        // A taxon page only lists the products of its taxon (the index holds the ancestors of each taxon).
        if (null !== $criteria->taxonScope) {
            $filters[] = ['term' => ['taxons' => $criteria->taxonScope]];
        }

        return $filters;
    }

    /**
     * What the visitor selected in the facets, by the filter key of the facet type that owns the selection.
     *
     * @return array<string, array<string, mixed>>
     */
    private function buildSelections(SearchCriteria $criteria): array
    {
        $selections = [];
        foreach ($this->facetTypes->all() as $handler) {
            $selections += $handler->buildFilters($criteria);
        }

        return $selections;
    }

    /**
     * @param array<string, array<string, mixed>> $selections
     *
     * @return array<string, mixed>
     */
    private function buildFacetAggregation(FacetDefinition $facet, array $selections): array
    {
        $handler = $this->facetTypes->get($facet->type);

        $others = $selections;
        unset($others[$handler->getFilterKey($facet)]);

        return [
            'filter' => [] === $others ? ['match_all' => new \stdClass()] : ['bool' => ['filter' => array_values($others)]],
            'aggs' => $handler->buildAggregation($facet),
        ];
    }

    /** @return array<int, array<string, mixed>|string> */
    private function buildSort(SearchCriteria $criteria): array
    {
        $missingLast = ['missing' => '_last'];

        return match ($criteria->sort) {
            SearchCriteria::SORT_NAME_ASC => [['name.raw' => 'asc'], ['id' => 'asc']],
            SearchCriteria::SORT_NAME_DESC => [['name.raw' => 'desc'], ['id' => 'asc']],
            SearchCriteria::SORT_PRICE_ASC => [['price_min' => ['order' => 'asc'] + $missingLast], ['id' => 'asc']],
            SearchCriteria::SORT_PRICE_DESC => [['price_max' => ['order' => 'desc'] + $missingLast], ['id' => 'asc']],
            SearchCriteria::SORT_NEWEST => [['created_at' => 'desc'], ['id' => 'desc']],
            SearchCriteria::SORT_POSITION => [
                ['taxon_positions.position' => ['order' => 'asc', 'nested' => [
                    'path' => 'taxon_positions',
                    'filter' => ['term' => ['taxon_positions.taxon' => $criteria->taxonScope]],
                ]] + $missingLast],
                ['created_at' => 'desc'],
                ['id' => 'desc'],
            ],
            default => ['_score', ['created_at' => 'desc'], ['id' => 'desc']],
        };
    }
}
