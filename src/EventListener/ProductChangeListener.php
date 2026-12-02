<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\EventListener;

use AKAWAKA\SyliusOpenSearchPlugin\Message\SyncProducts;
use AKAWAKA\SyliusOpenSearchPlugin\Message\SyncTaxonProducts;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Psr\Log\LoggerInterface;
use Sylius\Component\Core\Model\ChannelPricingInterface;
use Sylius\Component\Core\Model\ProductImageInterface;
use Sylius\Component\Core\Model\ProductTaxonInterface;
use Sylius\Component\Core\Model\ProductVariantInterface;
use Sylius\Component\Product\Model\ProductAttributeValueInterface;
use Sylius\Component\Product\Model\ProductInterface;
use Sylius\Component\Product\Model\ProductTranslationInterface;
use Sylius\Component\Product\Model\ProductVariantTranslationInterface;
use Sylius\Component\Taxonomy\Model\TaxonInterface;
use Sylius\Component\Taxonomy\Model\TaxonTranslationInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Notices what changes in the catalog (products, variants, prices, stock, taxons...) and asks,
 * once the flush succeeded, for the matching documents to be updated. A single message is sent
 * per flush, however many entities changed.
 *
 * Disabled with `akawaka_sylius_open_search.indexing.incremental.enabled: false`.
 */
final class ProductChangeListener
{
    private const CHUNK_SIZE = 100;

    /** @var array<int, ProductInterface> products touched by the flush, by object id (ids of new products are unknown until the flush) */
    private array $products = [];

    /** @var array<int, int> */
    private array $productIds = [];

    /** @var array<int, int> */
    private array $taxonIds = [];

    /** @param class-string $productTaxonClass */
    public function __construct(
        private readonly MessageBusInterface $bus,
        private readonly LoggerInterface $logger,
        private readonly string $productTaxonClass,
    ) {
    }

    public function onFlush(OnFlushEventArgs $event): void
    {
        $entityManager = $event->getObjectManager();
        $unitOfWork = $entityManager->getUnitOfWork();

        foreach ([...$unitOfWork->getScheduledEntityInsertions(), ...$unitOfWork->getScheduledEntityUpdates()] as $entity) {
            $this->collect($entity);
        }

        foreach ($unitOfWork->getScheduledEntityDeletions() as $entity) {
            $this->collect($entity);

            if ($entity instanceof TaxonInterface && $entityManager instanceof EntityManagerInterface) {
                $this->collectProductsOfDeletedTaxon($entityManager, $entity);
            }
        }
    }

    public function postFlush(): void
    {
        $productIds = $this->productIds;
        foreach ($this->products as $product) {
            if (null !== $product->getId()) {
                $productIds[(int) $product->getId()] = (int) $product->getId();
            }
        }
        $taxonIds = $this->taxonIds;
        $this->reset();

        if ([] === $productIds && [] === $taxonIds) {
            return;
        }

        try {
            foreach (array_chunk(array_values($productIds), self::CHUNK_SIZE) as $chunk) {
                $this->bus->dispatch(new SyncProducts($chunk));
            }
            foreach ($taxonIds as $taxonId) {
                $this->bus->dispatch(new SyncTaxonProducts($taxonId));
            }
        } catch (\Throwable $exception) {
            // The catalog is saved: do not fail the shop or the administration because of the search engine.
            // `akawaka:opensearch:reindex` repairs any drift.
            $this->logger->error('Could not update the OpenSearch index after a catalog change.', ['exception' => $exception]);
        }
    }

    public function onClear(): void
    {
        $this->reset();
    }

    private function collect(object $entity): void
    {
        $product = match (true) {
            $entity instanceof ProductInterface => $entity,
            $entity instanceof ProductTranslationInterface => $entity->getTranslatable(),
            $entity instanceof ProductVariantInterface => $entity->getProduct(),
            $entity instanceof ProductVariantTranslationInterface => $this->productOf($entity->getTranslatable()),
            $entity instanceof ChannelPricingInterface => $entity->getProductVariant()?->getProduct(),
            $entity instanceof ProductTaxonInterface => $entity->getProduct(),
            $entity instanceof ProductAttributeValueInterface => $entity->getProduct(),
            $entity instanceof ProductImageInterface => $this->productOf($entity->getOwner()),
            default => null,
        };

        if ($product instanceof ProductInterface) {
            $this->products[spl_object_id($product)] = $product;
            // Remember the id now: a deleted product has none left once the flush is over.
            if (null !== $product->getId()) {
                $this->productIds[(int) $product->getId()] = (int) $product->getId();
            }

            return;
        }

        $taxon = match (true) {
            $entity instanceof TaxonInterface => $entity,
            $entity instanceof TaxonTranslationInterface => $entity->getTranslatable(),
            default => null,
        };

        if ($taxon instanceof TaxonInterface && null !== $taxon->getId()) {
            $this->taxonIds[(int) $taxon->getId()] = (int) $taxon->getId();
        }
    }

    private function productOf(?object $owner): ?ProductInterface
    {
        return match (true) {
            $owner instanceof ProductInterface => $owner,
            $owner instanceof ProductVariantInterface => $owner->getProduct(),
            default => null,
        };
    }

    private function collectProductsOfDeletedTaxon(EntityManagerInterface $entityManager, TaxonInterface $taxon): void
    {
        /** @var array<int, int|string> $ids */
        $ids = $entityManager->createQueryBuilder()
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

        foreach ($ids as $id) {
            $this->productIds[(int) $id] = (int) $id;
        }
        // The taxon no longer exists: its products are synchronized directly.
        unset($this->taxonIds[(int) $taxon->getId()]);
    }

    private function reset(): void
    {
        $this->products = [];
        $this->productIds = [];
        $this->taxonIds = [];
    }
}
