<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor;

use AKAWAKA\SyliusOpenSearchPlugin\Document\Attribute\AsDocumentFieldContributor;
use AKAWAKA\SyliusOpenSearchPlugin\Document\DocumentContext;
use AKAWAKA\SyliusOpenSearchPlugin\Index\Mapping;
use Sylius\Component\Core\Model\ProductVariantInterface;

#[AsDocumentFieldContributor(searchBoost: ['sku' => 4.0])]
final class SkuContributor implements DocumentFieldContributorInterface
{
    public function getMapping(): array
    {
        return ['sku' => Mapping::normalizedKeyword()];
    }

    public function contribute(DocumentContext $context, array $document): array
    {
        return [
            ...$document,
            'sku' => array_values(array_filter(array_map(
                static fn (ProductVariantInterface $variant): ?string => $variant->getCode(),
                $context->variants,
            ))),
        ];
    }
}
