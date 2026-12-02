<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\EventListener;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\SearchSynonym;
use AKAWAKA\SyliusOpenSearchPlugin\EventListener\SynonymChangeListener;
use AKAWAKA\SyliusOpenSearchPlugin\Synonym\SynonymSynchronizer;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class SynonymChangeListenerTest extends TestCase
{
    public function test_it_synchronizes_once_after_a_flush_changing_synonyms(): void
    {
        $synchronizer = $this->createMock(SynonymSynchronizer::class);
        $synchronizer->expects(self::once())->method('sync')->willReturn([]);
        $listener = new SynonymChangeListener($synchronizer, $this->createMock(LoggerInterface::class));

        $listener->onFlush($this->event([new SearchSynonym(), new SearchSynonym()], [], []));
        $listener->postFlush();
        $listener->postFlush();
    }

    public function test_it_reacts_to_updates_and_deletions_too(): void
    {
        $synchronizer = $this->createMock(SynonymSynchronizer::class);
        $synchronizer->expects(self::exactly(2))->method('sync')->willReturn([]);
        $listener = new SynonymChangeListener($synchronizer, $this->createMock(LoggerInterface::class));

        $listener->onFlush($this->event([], [new SearchSynonym()], []));
        $listener->postFlush();
        $listener->onFlush($this->event([], [], [new SearchSynonym()]));
        $listener->postFlush();
    }

    public function test_it_ignores_flushes_without_synonyms(): void
    {
        $synchronizer = $this->createMock(SynonymSynchronizer::class);
        $synchronizer->expects(self::never())->method('sync');
        $listener = new SynonymChangeListener($synchronizer, $this->createMock(LoggerInterface::class));

        $listener->onFlush($this->event([new \stdClass()], [new \stdClass()], []));
        $listener->postFlush();
    }

    public function test_a_search_engine_failure_does_not_break_the_administration(): void
    {
        $synchronizer = $this->createMock(SynonymSynchronizer::class);
        $synchronizer->method('sync')->willThrowException(new \RuntimeException('OpenSearch is down'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');
        $listener = new SynonymChangeListener($synchronizer, $logger);

        $listener->onFlush($this->event([new SearchSynonym()], [], []));
        $listener->postFlush();

        $this->addToAssertionCount(1);
    }

    /**
     * @param array<int, object> $insertions
     * @param array<int, object> $updates
     * @param array<int, object> $deletions
     */
    private function event(array $insertions, array $updates, array $deletions): OnFlushEventArgs
    {
        $unitOfWork = $this->createMock(UnitOfWork::class);
        $unitOfWork->method('getScheduledEntityInsertions')->willReturn($insertions);
        $unitOfWork->method('getScheduledEntityUpdates')->willReturn($updates);
        $unitOfWork->method('getScheduledEntityDeletions')->willReturn($deletions);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getUnitOfWork')->willReturn($unitOfWork);

        return new OnFlushEventArgs($entityManager);
    }
}
