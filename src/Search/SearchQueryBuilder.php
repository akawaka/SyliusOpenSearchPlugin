<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search;

/**
 * Translates {@see SearchCriteria} into an OpenSearch request body.
 *
 * Text matching tolerates typos (fuzziness) and partial words (edge n-grams on the name).
 * The taxon filter is a post filter so the taxon facet still lists the sibling taxons.
 */
final class SearchQueryBuilder
{
    /**
     * @param array<string, float|int> $fields searched fields with their boost
     */
    public function __construct(
        private readonly array $fields,
        private readonly string $fuzziness = 'AUTO',
        private readonly int $fuzzyPrefixLength = 1,
        private readonly int $fuzzyMaxExpansions = 50,
        private readonly int $maxTaxonFacets = 50,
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
            'aggs' => ['taxons' => ['terms' => ['field' => 'taxons', 'size' => $this->maxTaxonFacets]]],
        ];

        if ([] !== $criteria->taxons) {
            $body['post_filter'] = ['terms' => ['taxons' => $criteria->taxons]];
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

        // A product matches a price range if at least one of its variants can fall into it.
        if (null !== $criteria->priceMin) {
            $filters[] = ['range' => ['price_max' => ['gte' => $criteria->priceMin]]];
        }
        if (null !== $criteria->priceMax) {
            $filters[] = ['range' => ['price_min' => ['lte' => $criteria->priceMax]]];
        }
        if ($criteria->inStockOnly) {
            $filters[] = ['term' => ['in_stock' => true]];
        }

        return $filters;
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
            default => ['_score', ['created_at' => 'desc'], ['id' => 'desc']],
        };
    }
}
