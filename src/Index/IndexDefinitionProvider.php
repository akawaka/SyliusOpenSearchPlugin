<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Index;

use AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor\DocumentFieldContributorInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Document\DefaultContributors;
use AKAWAKA\SyliusOpenSearchPlugin\Exception\DuplicatedFieldException;

/**
 * Builds the settings and mapping of a product index for a given locale.
 *
 * The "text_search" analyzer is distinct from "text_index" on purpose: query-time
 * only filters (synonyms) can be attached to it without reindexing.
 */
final class IndexDefinitionProvider
{
    /** The synonym filter refuses an empty rule list: this rule changes nothing. */
    public const NO_OP_RULE = 'akawakanoop => akawakanoop';

    private const LANGUAGES = [
        'fr' => ['stopwords' => '_french_', 'stemmer' => 'light_french', 'elision' => ['l', 'm', 't', 'qu', 'n', 's', 'j', 'd', 'c', 'jusqu', 'quoiqu', 'lorsqu', 'puisqu']],
        'en' => ['stopwords' => '_english_', 'stemmer' => 'light_english', 'elision' => null],
    ];

    /** @var iterable<DocumentFieldContributorInterface> */
    private readonly iterable $contributors;

    /** @param iterable<DocumentFieldContributorInterface>|null $contributors own the fields of the mapping; the built-in ones by default */
    public function __construct(
        private readonly int $numberOfShards = 1,
        private readonly int $numberOfReplicas = 0,
        ?iterable $contributors = null,
    ) {
        $this->contributors = $contributors ?? DefaultContributors::create();
    }

    /**
     * @param array<int, string> $synonymRules rules of the OpenSearch synonym syntax
     *
     * @return array{settings: array<string, mixed>, mappings: array<string, mixed>}
     */
    public function getDefinition(string $localeCode, array $synonymRules = []): array
    {
        return [
            'settings' => [
                'index' => [
                    'number_of_shards' => $this->numberOfShards,
                    'number_of_replicas' => $this->numberOfReplicas,
                ],
                'analysis' => $this->getAnalysis($localeCode, $synonymRules),
            ],
            'mappings' => $this->getMappings($synonymRules),
        ];
    }

    /**
     * Definition of the synonym filter, as it can be updated on an existing (closed) index.
     *
     * @param array<int, string> $synonymRules
     *
     * @return array<string, mixed>
     */
    public function getSynonymFilter(array $synonymRules): array
    {
        return [
            'type' => 'synonym_graph',
            // Ignores a rule the analysis chain cannot parse instead of failing the whole index.
            'lenient' => true,
            'synonyms' => [] === $synonymRules ? [self::NO_OP_RULE] : array_values($synonymRules),
        ];
    }

    /**
     * Fingerprint of the rules an index was built or updated with.
     *
     * @param array<int, string> $synonymRules
     */
    public static function hashSynonyms(array $synonymRules): string
    {
        $rules = array_values(array_unique($synonymRules));
        sort($rules);

        return sha1(implode("\n", $rules));
    }

    /**
     * @param array<int, string> $synonymRules
     *
     * @return array<string, mixed>
     */
    private function getAnalysis(string $localeCode, array $synonymRules): array
    {
        $language = self::LANGUAGES[strtolower(substr($localeCode, 0, 2))] ?? null;

        $filters = [
            'autocomplete_edge_ngram' => ['type' => 'edge_ngram', 'min_gram' => 2, 'max_gram' => 15],
            'search_synonyms' => $this->getSynonymFilter($synonymRules),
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
                // Synonyms are applied when searching only: changing them never needs a reindexation.
                // They come last so the rules go through the same analysis (stemming...) as the text.
                'text_search' => ['type' => 'custom', 'tokenizer' => 'standard', 'filter' => [...$textFilters, 'search_synonyms']],
                'autocomplete_index' => ['type' => 'custom', 'tokenizer' => 'standard', 'filter' => ['lowercase', 'asciifolding', 'autocomplete_edge_ngram']],
                'autocomplete_search' => ['type' => 'custom', 'tokenizer' => 'standard', 'filter' => ['lowercase', 'asciifolding']],
                'suggest_analyzer' => ['type' => 'custom', 'tokenizer' => 'standard', 'filter' => ['lowercase', 'asciifolding']],
            ],
        ];
    }

    /**
     * @param array<int, string> $synonymRules
     *
     * @return array<string, mixed>
     */
    private function getMappings(array $synonymRules): array
    {
        $properties = [];
        foreach ($this->contributors as $contributor) {
            foreach ($contributor->getMapping() as $field => $mapping) {
                if (isset($properties[$field])) {
                    throw DuplicatedFieldException::forField($field, $contributor);
                }

                $properties[$field] = $mapping;
            }
        }

        return [
            'dynamic' => 'strict',
            '_meta' => ['akawaka' => ['synonyms_hash' => self::hashSynonyms($synonymRules)]],
            'properties' => $properties,
        ];
    }
}
