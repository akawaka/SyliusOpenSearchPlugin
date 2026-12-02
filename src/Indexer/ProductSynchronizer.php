<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Indexer;

use AKAWAKA\SyliusOpenSearchPlugin\Document\ProductDocumentFactoryInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexManager;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexNameProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexTargetProvider;
use Doctrine\ORM\EntityManagerInterface;
use Sylius\Component\Channel\Repository\ChannelRepositoryInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Taxonomy\Model\TaxonInterface;

/**
 * Keeps the live indices in sync with a few products, without rebuilding anything.
 * Indices that do not exist yet are left alone: `akawaka:opensearch:reindex` creates them.
 */
final class ProductSynchronizer
{
    /**
     * @param ChannelRepositoryInterface<ChannelInterface> $channelRepository
     * @param class-string<ProductInterface> $productClass
     * @param class-string $productTaxonClass
     * @param class-string<TaxonInterface> $taxonClass
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ChannelRepositoryInterface $channelRepository,
        private readonly IndexManager $indexManager,
        private readonly IndexNameProvider $indexNameProvider,
        private readonly IndexTargetProvider $targetProvider,
        private readonly ProductDocumentFactoryInterface $documentFactory,
        private readonly string $productClass,
        private readonly string $productTaxonClass,
        private readonly string $taxonClass,
        private readonly int $batchSize = 500,
    ) {
    }

    /** @param array<int, int> $productIds */
    public function sync(array $productIds): void
    {
        $productIds = array_values(array_unique($productIds));
        if ([] === $productIds) {
            return;
        }

        /** @var array<int, ProductInterface> $products */
        $products = [];
        foreach ($this->entityManager->getRepository($this->productClass)->findBy(['id' => $productIds]) as $product) {
            $products[(int) $product->getId()] = $product;
        }

        foreach ($this->targetProvider->getTargets() as [$channelCode, $localeCode]) {
            $alias = $this->indexNameProvider->getAlias($channelCode, $localeCode);
            if ([] === $this->indexManager->getIndicesBehindAlias($alias)) {
                continue;
            }

            $channel = $this->channelRepository->findOneByCode($channelCode);
            if (!$channel instanceof ChannelInterface) {
                continue;
            }

            /** @var array<int|string, array<string, mixed>> $documents */
            $documents = [];
            $obsolete = [];
            foreach ($productIds as $id) {
                $product = $products[$id] ?? null;

                if ($product instanceof ProductInterface && $product->isEnabled() && $product->hasChannel($channel)) {
                    $documents[(string) $id] = $this->documentFactory->create($product, $channel, $localeCode);

                    continue;
                }

                $obsolete[] = (string) $id;
            }

            $this->indexManager->bulkIndex($alias, $documents);
            $this->indexManager->bulkDelete($alias, $obsolete);
        }
    }

    public function syncTaxon(int $taxonId): void
    {
        $taxon = $this->entityManager->find($this->taxonClass, $taxonId);
        if (!$taxon instanceof TaxonInterface) {
            return;
        }

        /** @var array<int, int|string> $ids */
        $ids = $this->entityManager->createQueryBuilder()
            ->select('DISTINCT IDENTITY(productTaxon.product)')
            ->from($this->productTaxonClass, 'productTaxon')
            ->innerJoin('productTaxon.taxon', 'taxon')
            ->andWhere('taxon.root = :root')
            ->andWhere('taxon.left >= :left')
            ->andWhere('taxon.right <= :right')
            ->setParameter('root', $taxon->getRoot())
            ->setParameter('left', $taxon->getLeft())
            ->setParameter('right', $taxon->getRight())
            ->getQuery()
            ->getSingleColumnResult()
        ;

        foreach (array_chunk(array_map('intval', $ids), max(1, $this->batchSize)) as $chunk) {
            $this->sync($chunk);
            $this->entityManager->clear();
        }
    }
}
