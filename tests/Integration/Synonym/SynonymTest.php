<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Integration\Synonym;

use AKAWAKA\SyliusOpenSearchPlugin\Client\ClientFactory;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexDefinitionProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexManager;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexNameProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexTargetProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Synonym\SynonymProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Synonym\SynonymSynchronizer;
use AKAWAKA\SyliusOpenSearchPlugin\Synonym\SynonymSyncResult;
use OpenSearch\Client;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** Requires a running OpenSearch (see compose.yml); skipped otherwise. */
final class SynonymTest extends TestCase
{
    private Client $client;

    private IndexManager $manager;

    private IndexNameProvider $names;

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
        $this->names = new IndexNameProvider($this->prefix, new MockClock('2026-12-02 10:00:00'));
        $this->manager = new IndexManager($this->client, $this->names, new IndexDefinitionProvider());
    }

    protected function tearDown(): void
    {
        if (isset($this->client)) {
            $this->client->indices()->delete(['index' => $this->prefix . '_*', 'ignore_unavailable' => true]);
        }
    }

    public function test_synonyms_given_at_creation_apply_to_searches(): void
    {
        $alias = $this->publish('en_US', ['mug, cup'], [1 => 'Red mug', 2 => 'Blue cup', 3 => 'Green teapot']);

        self::assertSame([1, 2], $this->search($alias, 'cup'), 'interchangeable terms');
        self::assertSame([1, 2], $this->search($alias, 'mug'));
        self::assertSame([3], $this->search($alias, 'teapot'));
    }

    public function test_one_way_synonyms_only_work_in_one_direction(): void
    {
        $alias = $this->publish('en_US', ['tee => tee, t-shirt'], [1 => 'Cotton t-shirt', 2 => 'Plain tee']);

        self::assertSame([1, 2], $this->search($alias, 'tee'), 'a visitor typing "tee" also finds t-shirts');
        self::assertSame([1], $this->search($alias, 't-shirt'), 'but "t-shirt" does not find tees');
    }

    public function test_multi_word_synonyms(): void
    {
        $alias = $this->publish('en_US', ['hoodie => hoodie, hooded sweatshirt'], [1 => 'Grey hooded sweatshirt', 2 => 'Blue hoodie', 3 => 'Grey sweatshirt']);

        self::assertSame([1, 2], $this->search($alias, 'hoodie'));
    }

    public function test_synonyms_go_through_the_language_analysis(): void
    {
        $alias = $this->publish('fr_FR', ['pull, chandail'], [1 => 'Pull rouge', 2 => 'Écharpe en laine']);

        self::assertSame([1], $this->search($alias, 'chandails'), 'plural form of a synonym');
        self::assertSame([1], $this->search($alias, 'CHANDAIL'), 'upper case');
    }

    public function test_synonyms_can_be_changed_on_a_live_index_without_reindexing(): void
    {
        $alias = $this->publish('en_US', [], [1 => 'Red mug', 2 => 'Blue cup']);
        $index = $this->manager->getIndicesBehindAlias($alias)[0];

        self::assertSame([], $this->search($alias, 'tasse'));

        $this->manager->updateSynonyms($index, ['mug, tasse']);
        self::assertSame([1], $this->search($alias, 'tasse'));
        self::assertSame(IndexDefinitionProvider::hashSynonyms(['mug, tasse']), $this->manager->getSynonymsHash($index));

        $this->manager->updateSynonyms($index, ['cup, tasse']);
        self::assertSame([2], $this->search($alias, 'tasse'), 'rules are replaced, not accumulated');

        $this->manager->updateSynonyms($index, []);
        self::assertSame([], $this->search($alias, 'tasse'), 'removing every rule works');

        self::assertSame([$index], $this->manager->getIndicesBehindAlias($alias), 'same index, no reindexation');
        self::assertSame(2, $this->client->count(['index' => $alias])['count'], 'documents untouched');
    }

    public function test_the_index_is_open_again_after_an_update(): void
    {
        $alias = $this->publish('en_US', [], [1 => 'Red mug']);
        $index = $this->manager->getIndicesBehindAlias($alias)[0];

        $this->manager->updateSynonyms($index, ['mug, tasse']);

        /** @var array<int, array{status: string, health: string}> $stats */
        $stats = $this->client->cat()->indices(['index' => $index, 'format' => 'json']);
        self::assertSame('open', $stats[0]['status']);
        self::assertSame('green', $stats[0]['health']);
    }

    public function test_an_unparsable_rule_does_not_break_the_index(): void
    {
        $alias = $this->publish('en_US', [], [1 => 'Red mug']);
        $index = $this->manager->getIndicesBehindAlias($alias)[0];

        $this->manager->updateSynonyms($index, ['mug => ', 'mug, tasse']);

        self::assertSame([1], $this->search($alias, 'mug'));
    }

    public function test_the_synchronizer_only_touches_outdated_indices(): void
    {
        $rules = ['mug, cup'];
        $alias = $this->publish('en_US', $rules, [1 => 'Red mug']);

        $synchronizer = $this->synchronizer(static function () use (&$rules): array {
            return $rules;
        });

        self::assertSame(SynonymSyncResult::UNCHANGED, $synchronizer->sync()[0]->status, 'built with the same rules');

        $rules = ['mug, cup', 'red, crimson'];
        $result = $synchronizer->sync()[0];
        self::assertSame(SynonymSyncResult::UPDATED, $result->status);
        self::assertSame(2, $result->rules);
        self::assertSame([1], $this->search($alias, 'crimson'));

        self::assertSame(SynonymSyncResult::UNCHANGED, $synchronizer->sync()[0]->status);
        self::assertSame(SynonymSyncResult::UPDATED, $synchronizer->sync(force: true)[0]->status);
    }

    public function test_documents_can_be_updated_and_removed_one_by_one(): void
    {
        $alias = $this->publish('en_US', [], [1 => 'Red mug', 2 => 'Blue cup']);

        $this->manager->bulkIndex($alias, ['3' => ['id' => 3, 'name' => 'Green mug', 'enabled' => true]]);
        $this->manager->bulkIndex($alias, ['1' => ['id' => 1, 'name' => 'Yellow mug', 'enabled' => true]]);
        $this->manager->bulkDelete($alias, ['2', '999']); // an unknown id is not an error
        $this->client->indices()->refresh(['index' => $alias]);

        self::assertSame([1, 3], $this->search($alias, 'mug'));
        self::assertSame([], $this->search($alias, 'red'), 'the old name is gone');
        self::assertSame([], $this->search($alias, 'cup'));

        $this->manager->bulkDelete($alias, []);
    }

    public function test_the_synchronizer_reports_an_alias_without_index(): void
    {
        $synchronizer = $this->synchronizer(static fn (): array => ['a, b']);

        self::assertSame(SynonymSyncResult::MISSING, $synchronizer->sync()[0]->status);
    }

    /**
     * @param array<int, string>    $rules
     * @param array<int, string>    $names product names by id
     */
    private function publish(string $locale, array $rules, array $names): string
    {
        $alias = $this->names->getAlias('WEB', $locale);
        $index = $this->manager->createIndex($alias, $locale, $rules);

        $documents = [];
        foreach ($names as $id => $name) {
            $documents[(string) $id] = ['id' => $id, 'name' => $name, 'enabled' => true];
        }
        $this->manager->bulkIndex($index, $documents);
        $this->manager->refresh($index);
        $this->manager->switchAlias($alias, $index);

        return $alias;
    }

    /** @return array<int, int> */
    private function search(string $alias, string $text): array
    {
        /** @var array{hits: array{hits: array<int, array{_id: string}>}} $response */
        $response = $this->client->search(['index' => $alias, 'body' => [
            '_source' => false,
            'sort' => [['id' => 'asc']],
            'query' => ['match' => ['name' => ['query' => $text, 'operator' => 'and']]],
        ]]);

        return array_map(static fn (array $hit): int => (int) $hit['_id'], $response['hits']['hits']);
    }

    private function synchronizer(callable $rules): SynonymSynchronizer
    {
        $targets = $this->createMock(IndexTargetProvider::class);
        $targets->method('getTargets')->willReturn([['WEB', 'en_US']]);

        $synonyms = $this->createMock(SynonymProvider::class);
        $synonyms->method('getRules')->willReturnCallback(static fn (): array => $rules());

        return new SynonymSynchronizer($targets, $this->names, $this->manager, $synonyms);
    }
}
