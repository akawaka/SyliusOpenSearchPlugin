<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Integration\Index;

use AKAWAKA\SyliusOpenSearchPlugin\Client\ClientFactory;
use AKAWAKA\SyliusOpenSearchPlugin\Exception\IndexingFailedException;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexDefinitionProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexManager;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexNameProvider;
use OpenSearch\Client;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** Requires a running OpenSearch (see compose.yml); skipped otherwise. */
final class IndexManagerTest extends TestCase
{
    private Client $client;

    private IndexManager $manager;

    private MockClock $clock;

    private string $prefix;

    protected function setUp(): void
    {
        $url = getenv('OPENSEARCH_URL') ?: 'http://localhost:9200';
        $this->client = ClientFactory::create(['hosts' => [$url], 'username' => null, 'password' => null, 'ssl_verification' => false]);

        try {
            $this->client->ping() ?: throw new \RuntimeException('no ping');
        } catch (\Throwable) {
            self::markTestSkipped('OpenSearch is not reachable at ' . $url);
        }

        $this->prefix = 'akawaka_test_' . bin2hex(random_bytes(4));
        $this->clock = new MockClock('2026-12-02 10:00:00');
        $this->manager = new IndexManager(
            $this->client,
            new IndexNameProvider($this->prefix, $this->clock),
            new IndexDefinitionProvider(),
        );
    }

    protected function tearDown(): void
    {
        if (isset($this->client)) {
            $this->client->indices()->delete(['index' => $this->prefix . '_*', 'ignore_unavailable' => true]);
        }
    }

    public function test_french_analyzer_folds_accents_elisions_and_plurals(): void
    {
        $index = $this->manager->createIndex($this->prefix . '_web_fr_fr', 'fr_FR');

        self::assertSame($this->tokens($index, 'text_index', 'Les chaussures'), $this->tokens($index, 'text_index', 'chaussure'));
        self::assertSame($this->tokens($index, 'text_index', "l'écharpe"), $this->tokens($index, 'text_index', 'echarpe'));
    }

    public function test_english_analyzer_stems(): void
    {
        $index = $this->manager->createIndex($this->prefix . '_web_en_us', 'en_US');

        self::assertSame($this->tokens($index, 'text_index', 'mugs'), $this->tokens($index, 'text_index', 'mug'));
    }

    public function test_indexed_products_are_searchable_with_fuzziness_autocomplete_and_suggestions(): void
    {
        $alias = $this->prefix . '_web_en_us';
        $index = $this->manager->createIndex($alias, 'en_US');

        $count = $this->manager->bulkIndex($index, [
            '1' => $this->document(1, 'MUG', 'Red coffee mug'),
            '2' => $this->document(2, 'TEA', 'Green tea pot'),
        ]);
        $this->manager->refresh($index);
        $this->manager->switchAlias($alias, $index);

        self::assertSame(2, $count);

        // Approximation: "cofee" (typo) still finds the mug.
        self::assertSame(['MUG'], $this->search($alias, ['match' => ['name' => ['query' => 'cofee', 'fuzziness' => 'AUTO']]]));
        // Autocomplete: a prefix of a word.
        self::assertSame(['TEA'], $this->search($alias, ['match' => ['name.autocomplete' => 'pot']]));
        self::assertSame(['MUG'], $this->search($alias, ['match' => ['name.autocomplete' => 'cof']]));

        /** @var array{suggest: array{names: array<int, array{options: array<int, array{text: string}>}>}} $response */
        $response = $this->client->search(['index' => $alias, 'body' => [
            'size' => 0,
            'suggest' => ['names' => ['prefix' => 'cof', 'completion' => ['field' => 'suggest']]],
        ]]);
        self::assertSame('coffee mug', $response['suggest']['names'][0]['options'][0]['text']);
    }

    public function test_switching_alias_removes_the_previous_index_atomically(): void
    {
        $alias = $this->prefix . '_web_en_us';

        $first = $this->manager->createIndex($alias, 'en_US');
        self::assertSame([], $this->manager->switchAlias($alias, $first));

        $this->clock->sleep(1);
        $second = $this->manager->createIndex($alias, 'en_US');
        $removed = $this->manager->switchAlias($alias, $second);

        self::assertNotSame($first, $second);
        self::assertSame([$first], $removed);
        self::assertSame([$second], $this->manager->getIndicesBehindAlias($alias));
        self::assertFalse($this->client->indices()->exists(['index' => $first]));
    }

    public function test_bulk_errors_are_reported(): void
    {
        $index = $this->manager->createIndex($this->prefix . '_web_en_us', 'en_US');

        $this->expectException(IndexingFailedException::class);
        $this->expectExceptionMessage('[1]');

        // Mapping is strict: an unknown field must be rejected.
        $this->manager->bulkIndex($index, ['1' => ['unknown_field' => 'x']]);
    }

    public function test_unknown_alias_has_no_indices(): void
    {
        self::assertSame([], $this->manager->getIndicesBehindAlias($this->prefix . '_nope'));
    }

    /** @return array<int, string> */
    private function tokens(string $index, string $analyzer, string $text): array
    {
        /** @var array{tokens: array<int, array{token: string}>} $response */
        $response = $this->client->indices()->analyze(['index' => $index, 'body' => ['analyzer' => $analyzer, 'text' => $text]]);

        return array_map(static fn (array $token): string => $token['token'], $response['tokens']);
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return array<int, string>
     */
    private function search(string $alias, array $query): array
    {
        /** @var array{hits: array{hits: array<int, array{_source: array{code: string}}>}} $response */
        $response = $this->client->search(['index' => $alias, 'body' => ['query' => $query]]);

        return array_map(static fn (array $hit): string => $hit['_source']['code'], $response['hits']['hits']);
    }

    /** @return array<string, mixed> */
    private function document(int $id, string $code, string $name): array
    {
        $words = explode(' ', strtolower($name));

        return [
            'id' => $id,
            'code' => $code,
            'name' => $name,
            'suggest' => ['input' => array_map(static fn (int $i): string => implode(' ', array_slice($words, $i)), array_keys($words))],
            'enabled' => true,
            'in_stock' => true,
            'price' => 1000,
            'price_min' => 1000,
            'price_max' => 1000,
        ];
    }
}
