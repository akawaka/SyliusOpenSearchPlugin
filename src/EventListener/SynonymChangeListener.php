<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\EventListener;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\SearchSynonymInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Synonym\SynonymSynchronizer;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Psr\Log\LoggerInterface;

/**
 * Applies the synonyms to the indices as soon as they are saved in the administration:
 * a single synchronization per flush, whatever the number of synonyms that changed.
 */
final class SynonymChangeListener
{
    private bool $changed = false;

    private bool $synchronizing = false;

    public function __construct(
        private readonly SynonymSynchronizer $synchronizer,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function onFlush(OnFlushEventArgs $event): void
    {
        $unitOfWork = $event->getObjectManager()->getUnitOfWork();

        $entities = [
            ...$unitOfWork->getScheduledEntityInsertions(),
            ...$unitOfWork->getScheduledEntityUpdates(),
            ...$unitOfWork->getScheduledEntityDeletions(),
        ];

        foreach ($entities as $entity) {
            if ($entity instanceof SearchSynonymInterface) {
                $this->changed = true;

                return;
            }
        }
    }

    public function postFlush(): void
    {
        if (!$this->changed || $this->synchronizing) {
            return;
        }

        $this->changed = false;
        $this->synchronizing = true;

        try {
            $this->synchronizer->sync();
        } catch (\Throwable $exception) {
            // The synonyms are saved: do not fail the administration because of the search engine.
            // `akawaka:opensearch:synonyms:sync` applies them once OpenSearch is back.
            $this->logger->error('Could not apply the search synonyms to OpenSearch.', ['exception' => $exception]);
        } finally {
            $this->synchronizing = false;
        }
    }
}
