<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Indexer;

use AKAWAKA\SyliusOpenSearchPlugin\Document\ProductDocumentFactoryInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexManager;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexNameProvider;
use Doctrine\ORM\EntityManagerInterface;
use Sylius\Component\Channel\Repository\ChannelRepositoryInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\ProductInterface;

/**
 * Rebuilds every product index (one per channel and locale) from scratch.
 *
 * A new index is filled next to the live one, then the alias is switched atomically:
 * searches are never interrupted, and a failure leaves the live index untouched.
 */
final class ProductReindexer
{
    /**
     * @param ChannelRepositoryInterface<ChannelInterface> $channelRepository
     * @param class-string<ProductInterface> $productClass
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ChannelRepositoryInterface $channelRepository,
        private readonly IndexManager $indexManager,
        private readonly IndexNameProvider $indexNameProvider,
        private readonly ProductDocumentFactoryInterface $documentFactory,
        private readonly string $productClass,
        private readonly int $batchSize = 500,
    ) {
    }

    /**
     * @param ?callable(string $alias, int $indexed): void $onProgress
     *
     * @return array<int, ReindexResult>
     */
    public function reindex(?string $channelCode = null, ?string $localeCode = null, ?callable $onProgress = null): array
    {
        $results = [];

        foreach ($this->getTargets($channelCode, $localeCode) as [$channelCode, $locale]) {
            $results[] = $this->reindexChannelLocale($channelCode, $locale, $onProgress);
        }

        return $results;
    }

    /** @return array<int, array{0: string, 1: string}> */
    private function getTargets(?string $channelCode, ?string $localeCode): array
    {
        $targets = [];

        /** @var ChannelInterface $channel */
        foreach ($this->channelRepository->findAll() as $channel) {
            if (null !== $channelCode && $channel->getCode() !== $channelCode) {
                continue;
            }

            foreach ($channel->getLocales() as $locale) {
                if (null !== $localeCode && $locale->getCode() !== $localeCode) {
                    continue;
                }

                $targets[] = [(string) $channel->getCode(), (string) $locale->getCode()];
            }
        }

        return $targets;
    }

    /** @param ?callable(string $alias, int $indexed): void $onProgress */
    private function reindexChannelLocale(string $channelCode, string $localeCode, ?callable $onProgress): ReindexResult
    {
        $alias = $this->indexNameProvider->getAlias($channelCode, $localeCode);
        $index = $this->indexManager->createIndex($alias, $localeCode);
        $total = 0;

        try {
            $lastId = 0;
            do {
                // The entity manager is cleared between batches, so the channel is reloaded each time.
                $channel = $this->channelRepository->findOneByCode($channelCode);
                if (!$channel instanceof ChannelInterface) {
                    throw new \RuntimeException(sprintf('Channel "%s" disappeared during reindexing.', $channelCode));
                }

                $products = $this->fetchBatch($channelCode, $lastId);

                $documents = [];
                foreach ($products as $product) {
                    $documents[(string) $product->getId()] = $this->documentFactory->create($product, $channel, $localeCode);
                    $lastId = (int) $product->getId();
                }

                $total += $this->indexManager->bulkIndex($index, $documents);
                $this->entityManager->clear();

                if (null !== $onProgress) {
                    $onProgress($alias, $total);
                }
            } while (count($products) === $this->batchSize);

            $this->indexManager->refresh($index);
            $removed = $this->indexManager->switchAlias($alias, $index);
        } catch (\Throwable $exception) {
            $this->indexManager->deleteIndex($index);

            throw $exception;
        }

        return new ReindexResult($alias, $index, $total, $removed);
    }

    /** @return array<int, ProductInterface> */
    private function fetchBatch(string $channelCode, int $afterId): array
    {
        /** @var array<int, ProductInterface> $products */
        $products = $this->entityManager->createQueryBuilder()
            ->select('product')
            ->from($this->productClass, 'product')
            ->innerJoin('product.channels', 'channel')
            ->andWhere('channel.code = :channel')
            ->andWhere('product.enabled = true')
            ->andWhere('product.id > :afterId')
            ->setParameter('channel', $channelCode)
            ->setParameter('afterId', $afterId)
            ->orderBy('product.id', 'ASC')
            ->setMaxResults($this->batchSize)
            ->getQuery()
            ->getResult()
        ;

        return $products;
    }
}
