<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Synonym;

use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexDefinitionProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexManager;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexNameProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexTargetProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Synonym\SynonymProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Synonym\SynonymSynchronizer;
use AKAWAKA\SyliusOpenSearchPlugin\Synonym\SynonymSyncResult;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class SynonymSynchronizerTest extends TestCase
{
    private const RULES = ['pull, sweater'];

    private IndexManager&MockObject $indexManager;

    private SynonymSynchronizer $synchronizer;

    protected function setUp(): void
    {
        $targets = $this->createMock(IndexTargetProvider::class);
        $targets->method('getTargets')->willReturn([['WEB', 'en_US'], ['WEB', 'fr_FR']]);

        $synonyms = $this->createMock(SynonymProvider::class);
        $synonyms->method('getRules')->willReturn(self::RULES);

        $this->indexManager = $this->createMock(IndexManager::class);
        $this->synchronizer = new SynonymSynchronizer($targets, new IndexNameProvider('p', new MockClock()), $this->indexManager, $synonyms);
    }

    public function test_it_updates_the_indices_whose_synonyms_are_outdated(): void
    {
        $this->indexManager->method('getIndicesBehindAlias')->willReturnMap([
            ['p_web_en_us', ['p_web_en_us_1']],
            ['p_web_fr_fr', ['p_web_fr_fr_1']],
        ]);
        $this->indexManager->method('getSynonymsHash')->willReturn('outdated');
        $this->indexManager->expects(self::exactly(2))->method('updateSynonyms')->with(self::anything(), self::RULES);

        $results = $this->synchronizer->sync();

        self::assertSame([SynonymSyncResult::UPDATED, SynonymSyncResult::UPDATED], array_map(static fn ($r) => $r->status, $results));
        self::assertSame(['p_web_en_us_1'], $results[0]->indices);
        self::assertSame(1, $results[0]->rules);
    }

    public function test_it_leaves_up_to_date_indices_alone(): void
    {
        $this->indexManager->method('getIndicesBehindAlias')->willReturn(['idx']);
        $this->indexManager->method('getSynonymsHash')->willReturn(IndexDefinitionProvider::hashSynonyms(self::RULES));
        $this->indexManager->expects(self::never())->method('updateSynonyms');

        $results = $this->synchronizer->sync();

        self::assertSame(SynonymSyncResult::UNCHANGED, $results[0]->status);
    }

    public function test_force_updates_even_up_to_date_indices(): void
    {
        $this->indexManager->method('getIndicesBehindAlias')->willReturn(['idx']);
        $this->indexManager->method('getSynonymsHash')->willReturn(IndexDefinitionProvider::hashSynonyms(self::RULES));
        $this->indexManager->expects(self::exactly(2))->method('updateSynonyms');

        $this->synchronizer->sync(force: true);
    }

    public function test_it_reports_aliases_without_index(): void
    {
        $this->indexManager->method('getIndicesBehindAlias')->willReturn([]);
        $this->indexManager->expects(self::never())->method('updateSynonyms');

        self::assertSame(SynonymSyncResult::MISSING, $this->synchronizer->sync()[0]->status);
    }
}
