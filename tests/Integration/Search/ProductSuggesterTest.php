<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Integration\Search;

use AKAWAKA\SyliusOpenSearchPlugin\Client\ClientFactory;
use AKAWAKA\SyliusOpenSearchPlugin\Exception\SearchUnavailableException;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexDefinitionProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexManager;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexNameProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Search\ProductSuggester;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SuggestQueryBuilder;
use OpenSearch\Client;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** Requires a running OpenSearch (see compose.yml); skipped otherwise. */
final class ProductSuggesterTest extends TestCase
{
    private Client $client;

    private ProductSuggester $suggester;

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
        $names = new IndexNameProvider($this->prefix, new MockClock('2026-12-02 10:00:00'));
        $manager = new IndexManager($this->client, $names, new IndexDefinitionProvider());
        $this->suggester = new ProductSuggester($this->client, $names, new SuggestQueryBuilder(5, 5));

        $alias = $names->getAlias('WEB', 'fr_FR');
        $index = $manager->createIndex($alias, 'fr_FR');
        $manager->bulkIndex($index, [
            '1' => $this->document(1, 'Mug à café rouge'),
            '2' => $this->document(2, 'Cafetière italienne'),
            '3' => $this->document(3, 'Théière en fonte'),
            '4' => $this->document(4, 'Écharpe en laine'),
        ]);
        $manager->refresh($index);
        $manager->switchAlias($alias, $index);
    }

    protected function tearDown(): void
    {
        if (isset($this->client)) {
            $this->client->indices()->delete(['index' => $this->prefix . '_*', 'ignore_unavailable' => true]);
        }
    }

    public function test_it_suggests_products_from_a_partial_word(): void
    {
        $result = $this->suggest('caf');

        self::assertEqualsCanonicalizing([1, 2], $result->productIds);
    }

    public function test_it_ignores_accents_when_suggesting(): void
    {
        self::assertSame([3], $this->suggest('theie')->productIds, 'typo + missing accents');
        self::assertSame([4], $this->suggest('echarpe')->productIds);
    }

    public function test_it_completes_search_terms_from_any_word_of_the_name(): void
    {
        $result = $this->suggest('rou');

        self::assertContains('rouge', array_map('mb_strtolower', $result->terms));
    }

    public function test_it_does_not_suggest_what_is_already_typed(): void
    {
        self::assertNotContains('cafetière italienne', array_map('mb_strtolower', $this->suggest('Cafetière italienne')->terms));
    }

    public function test_it_returns_nothing_for_unknown_text_or_blank_query(): void
    {
        self::assertTrue($this->suggest('zzzzzz')->isEmpty());
        self::assertTrue($this->suggest('   ')->isEmpty());
    }

    public function test_it_reports_an_unavailable_search_engine(): void
    {
        $this->expectException(SearchUnavailableException::class);

        (new ProductSuggester($this->client, new IndexNameProvider('does_not_exist', new MockClock()), new SuggestQueryBuilder()))
            ->suggest('WEB', 'fr_FR', 'mug');
    }

    private function suggest(string $query): \AKAWAKA\SyliusOpenSearchPlugin\Search\SuggestResult
    {
        return $this->suggester->suggest('WEB', 'fr_FR', $query);
    }

    /** @return array<string, mixed> */
    private function document(int $id, string $name): array
    {
        $words = explode(' ', $name);

        return [
            'id' => $id,
            'name' => $name,
            'enabled' => true,
            'suggest' => ['input' => array_map(static fn (int $i): string => implode(' ', array_slice($words, $i)), array_keys($words))],
        ];
    }
}
