<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search;

/**
 * Builds the single request behind the autocomplete: the best matching products
 * (edge n-grams, so a partially typed word matches) plus completed search terms.
 */
final class SuggestQueryBuilder
{
    public function __construct(
        private readonly int $productSuggestions = 5,
        private readonly int $termSuggestions = 5,
        private readonly string $fuzziness = 'AUTO',
        private readonly int $fuzzyPrefixLength = 1,
    ) {
    }

    /** @return array<string, mixed> */
    public function build(string $query): array
    {
        $body = [
            '_source' => false,
            'size' => $this->productSuggestions,
            'query' => ['bool' => [
                'must' => [['bool' => [
                    'should' => [
                        ['match' => ['name.autocomplete' => ['query' => $query, 'operator' => 'and']]],
                        // Typos: lower weight so exact prefixes stay on top.
                        ['match' => ['name' => [
                            'query' => $query,
                            'operator' => 'and',
                            'fuzziness' => $this->fuzziness,
                            'prefix_length' => $this->fuzzyPrefixLength,
                            'boost' => 0.5,
                        ]]],
                    ],
                    'minimum_should_match' => 1,
                ]]],
                'filter' => [['term' => ['enabled' => true]]],
            ]],
        ];

        if ($this->termSuggestions > 0) {
            $body['suggest'] = ['terms' => [
                'prefix' => $query,
                'completion' => [
                    'field' => 'suggest',
                    'size' => $this->termSuggestions,
                    'skip_duplicates' => true,
                    'fuzzy' => ['fuzziness' => 1, 'prefix_length' => $this->fuzzyPrefixLength],
                ],
            ]];
        }

        return $body;
    }
}
