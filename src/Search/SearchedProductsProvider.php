<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search;

use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Repository\ProductRepositoryInterface;

/**
 * OpenSearch finds and ranks the products, Doctrine provides the entities, so the
 * storefront renders them exactly as everywhere else (prices, promotions, images).
 */
class SearchedProductsProvider
{
    /** @param ProductRepositoryInterface<ProductInterface> $productRepository */
    public function __construct(private readonly ProductRepositoryInterface $productRepository)
    {
    }

    /**
     * Keeps the order of $productIds and silently drops products that vanished or
     * were disabled since the last indexation.
     *
     * @param array<int, int> $productIds
     *
     * @return array<int, ProductInterface>
     */
    public function getProducts(array $productIds, ChannelInterface $channel): array
    {
        if ([] === $productIds) {
            return [];
        }

        $byId = [];
        foreach ($this->productRepository->findBy(['id' => $productIds]) as $product) {
            $byId[(int) $product->getId()] = $product;
        }

        $products = [];
        foreach ($productIds as $id) {
            $product = $byId[$id] ?? null;
            if (null !== $product && $product->isEnabled() && $product->hasChannel($channel)) {
                $products[] = $product;
            }
        }

        return $products;
    }
}
