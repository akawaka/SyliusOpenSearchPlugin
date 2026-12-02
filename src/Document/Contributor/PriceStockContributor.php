<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor;

use AKAWAKA\SyliusOpenSearchPlugin\Document\Attribute\AsDocumentFieldContributor;
use AKAWAKA\SyliusOpenSearchPlugin\Document\DocumentContext;

#[AsDocumentFieldContributor]
final class PriceStockContributor implements DocumentFieldContributorInterface
{
    public function getMapping(): array
    {
        return [
            'price_min' => ['type' => 'long'],
            'price_max' => ['type' => 'long'],
            'in_stock' => ['type' => 'boolean'],
        ];
    }

    public function contribute(DocumentContext $context, array $document): array
    {
        $prices = [];
        $inStock = false;

        foreach ($context->variants as $variant) {
            $price = $variant->getChannelPricingForChannel($context->channel)?->getPrice();
            if (null !== $price) {
                $prices[] = $price;
            }

            $inStock = $inStock || $variant->isInStock();
        }

        return [
            ...$document,
            'price_min' => [] === $prices ? null : min($prices),
            'price_max' => [] === $prices ? null : max($prices),
            'in_stock' => $inStock,
        ];
    }
}
