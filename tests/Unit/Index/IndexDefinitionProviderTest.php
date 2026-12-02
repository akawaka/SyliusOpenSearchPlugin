<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Index;

use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexDefinitionProvider;
use PHPUnit\Framework\TestCase;

final class IndexDefinitionProviderTest extends TestCase
{
    public function test_it_applies_shards_and_replicas(): void
    {
        $definition = (new IndexDefinitionProvider(3, 2))->getDefinition('en_US');

        self::assertSame(3, $definition['settings']['index']['number_of_shards']);
        self::assertSame(2, $definition['settings']['index']['number_of_replicas']);
    }

    public function test_french_analyzers_use_elision_and_french_stemming(): void
    {
        $analysis = (new IndexDefinitionProvider())->getDefinition('fr_FR')['settings']['analysis'];

        self::assertSame('light_french', $analysis['filter']['language_stemmer']['language']);
        self::assertSame('_french_', $analysis['filter']['language_stop']['stopwords']);
        self::assertSame(
            ['language_elision', 'lowercase', 'asciifolding', 'language_stop', 'language_stemmer'],
            $analysis['analyzer']['text_index']['filter'],
        );
    }

    public function test_english_analyzers_use_english_stemming_without_elision(): void
    {
        $analysis = (new IndexDefinitionProvider())->getDefinition('en_US')['settings']['analysis'];

        self::assertSame('light_english', $analysis['filter']['language_stemmer']['language']);
        self::assertArrayNotHasKey('language_elision', $analysis['filter']);
    }

    public function test_unknown_languages_fall_back_to_a_plain_analysis_chain(): void
    {
        $analysis = (new IndexDefinitionProvider())->getDefinition('ja_JP')['settings']['analysis'];

        self::assertSame(['lowercase', 'asciifolding'], $analysis['analyzer']['text_index']['filter']);
    }

    public function test_search_and_index_analyzers_are_distinct_so_synonyms_can_target_search_only(): void
    {
        $analyzers = (new IndexDefinitionProvider())->getDefinition('en_US')['settings']['analysis']['analyzer'];
        $properties = (new IndexDefinitionProvider())->getDefinition('en_US')['mappings']['properties'];

        self::assertArrayHasKey('text_search', $analyzers);
        self::assertSame('text_index', $properties['name']['analyzer']);
        self::assertSame('text_search', $properties['name']['search_analyzer']);
    }

    public function test_mapping_is_strict_and_exposes_autocomplete_fields(): void
    {
        $mappings = (new IndexDefinitionProvider())->getDefinition('en_US')['mappings'];

        self::assertSame('strict', $mappings['dynamic']);
        self::assertSame('completion', $mappings['properties']['suggest']['type']);
        self::assertArrayHasKey('autocomplete', $mappings['properties']['name']['fields']);
    }

    public function test_synonyms_are_applied_at_search_time_only_and_after_stemming(): void
    {
        $analysis = (new IndexDefinitionProvider())->getDefinition('fr_FR', ['pull, sweater'])['settings']['analysis'];

        self::assertSame('synonym_graph', $analysis['filter']['search_synonyms']['type']);
        self::assertSame(['pull, sweater'], $analysis['filter']['search_synonyms']['synonyms']);
        self::assertSame('search_synonyms', array_last($analysis['analyzer']['text_search']['filter']));
        self::assertNotContains('search_synonyms', $analysis['analyzer']['text_index']['filter']);
    }

    public function test_the_synonym_filter_is_never_empty(): void
    {
        $filter = (new IndexDefinitionProvider())->getSynonymFilter([]);

        self::assertSame([IndexDefinitionProvider::NO_OP_RULE], $filter['synonyms']);
        self::assertTrue($filter['lenient']);
    }

    public function test_the_index_remembers_the_fingerprint_of_its_synonyms(): void
    {
        $mappings = (new IndexDefinitionProvider())->getDefinition('en_US', ['a, b'])['mappings'];

        self::assertSame(IndexDefinitionProvider::hashSynonyms(['a, b']), $mappings['_meta']['akawaka']['synonyms_hash']);
    }

    public function test_the_fingerprint_does_not_depend_on_the_order_or_duplicates(): void
    {
        self::assertSame(IndexDefinitionProvider::hashSynonyms(['a, b', 'c, d']), IndexDefinitionProvider::hashSynonyms(['c, d', 'a, b', 'a, b']));
        self::assertNotSame(IndexDefinitionProvider::hashSynonyms(['a, b']), IndexDefinitionProvider::hashSynonyms(['a, c']));
        self::assertNotSame(IndexDefinitionProvider::hashSynonyms([]), IndexDefinitionProvider::hashSynonyms(['a, b']));
    }
}
