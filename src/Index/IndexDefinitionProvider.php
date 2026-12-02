<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Index;

/**
 * Builds the settings and mapping of a product index for a given locale.
 *
 * The "text_search" analyzer is distinct from "text_index" on purpose: query-time
 * only filters (synonyms) can be attached to it without reindexing.
 */
final class IndexDefinitionProvider
{
    private const LANGUAGES = [
        'fr' => ['stopwords' => '_french_', 'stemmer' => 'light_french', 'elision' => ['l', 'm', 't', 'qu', 'n', 's', 'j', 'd', 'c', 'jusqu', 'quoiqu', 'lorsqu', 'puisqu']],
        'en' => ['stopwords' => '_english_', 'stemmer' => 'light_english', 'elision' => null],
    ];

    public function __construct(
        private readonly int $numberOfShards = 1,
        private readonly int $numberOfReplicas = 0,
    ) {
    }

    /** @return array{settings: array<string, mixed>, mappings: array<string, mixed>} */
    public function getDefinition(string $localeCode): array
    {
        return [
            'settings' => [
                'index' => [
                    'number_of_shards' => $this->numberOfShards,
                    'number_of_replicas' => $this->numberOfReplicas,
                ],
                'analysis' => $this->getAnalysis($localeCode),
            ],
            'mappings' => $this->getMappings(),
        ];
    }

    /** @return array<string, mixed> */
    private function getAnalysis(string $localeCode): array
    {
        $language = self::LANGUAGES[strtolower(substr($localeCode, 0, 2))] ?? null;

        $filters = [
            'autocomplete_edge_ngram' => ['type' => 'edge_ngram', 'min_gram' => 2, 'max_gram' => 15],
        ];
        $textFilters = ['lowercase', 'asciifolding'];

        if (null !== $language) {
            $filters['language_stop'] = ['type' => 'stop', 'stopwords' => $language['stopwords']];
            $filters['language_stemmer'] = ['type' => 'stemmer', 'language' => $language['stemmer']];
            $textFilters = ['lowercase', 'asciifolding', 'language_stop', 'language_stemmer'];

            if (null !== $language['elision']) {
                $filters['language_elision'] = ['type' => 'elision', 'articles' => $language['elision'], 'articles_case' => true];
                array_unshift($textFilters, 'language_elision');
            }
        }

        return [
            'filter' => $filters,
            'normalizer' => [
                'lowercase_normalizer' => ['type' => 'custom', 'filter' => ['lowercase', 'asciifolding']],
            ],
            'analyzer' => [
                'text_index' => ['type' => 'custom', 'tokenizer' => 'standard', 'filter' => $textFilters],
                'text_search' => ['type' => 'custom', 'tokenizer' => 'standard', 'filter' => $textFilters],
                'autocomplete_index' => ['type' => 'custom', 'tokenizer' => 'standard', 'filter' => ['lowercase', 'asciifolding', 'autocomplete_edge_ngram']],
                'autocomplete_search' => ['type' => 'custom', 'tokenizer' => 'standard', 'filter' => ['lowercase', 'asciifolding']],
                'suggest_analyzer' => ['type' => 'custom', 'tokenizer' => 'standard', 'filter' => ['lowercase', 'asciifolding']],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function getMappings(): array
    {
        $text = ['type' => 'text', 'analyzer' => 'text_index', 'search_analyzer' => 'text_search'];

        return [
            'dynamic' => 'strict',
            'properties' => [
                'id' => ['type' => 'long'],
                'code' => ['type' => 'keyword'],
                'slug' => ['type' => 'keyword'],
                'enabled' => ['type' => 'boolean'],
                'created_at' => ['type' => 'date'],
                'updated_at' => ['type' => 'date'],
                'name' => $text + [
                    'fields' => [
                        'autocomplete' => ['type' => 'text', 'analyzer' => 'autocomplete_index', 'search_analyzer' => 'autocomplete_search'],
                        'raw' => ['type' => 'keyword', 'normalizer' => 'lowercase_normalizer'],
                    ],
                ],
                'suggest' => ['type' => 'completion', 'analyzer' => 'suggest_analyzer', 'search_analyzer' => 'suggest_analyzer'],
                'sku' => ['type' => 'keyword', 'normalizer' => 'lowercase_normalizer'],
                'description' => $text,
                'short_description' => $text,
                'main_taxon' => ['type' => 'keyword'],
                'taxons' => ['type' => 'keyword'],
                'taxon_names' => $text,
                'attributes' => [
                    'type' => 'nested',
                    'properties' => [
                        'code' => ['type' => 'keyword'],
                        'name' => ['type' => 'keyword'],
                        'value' => ['type' => 'keyword', 'ignore_above' => 256],
                    ],
                ],
                'options' => [
                    'type' => 'nested',
                    'properties' => [
                        'code' => ['type' => 'keyword'],
                        'value' => ['type' => 'keyword'],
                        'label' => ['type' => 'keyword'],
                    ],
                ],
                'price_min' => ['type' => 'long'],
                'price_max' => ['type' => 'long'],
                'in_stock' => ['type' => 'boolean'],
                'image' => ['type' => 'keyword', 'index' => false, 'doc_values' => false],
            ],
        ];
    }
}
