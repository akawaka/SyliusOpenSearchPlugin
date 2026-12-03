<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor;

use AKAWAKA\SyliusOpenSearchPlugin\Document\Attribute\AsDocumentFieldContributor;
use AKAWAKA\SyliusOpenSearchPlugin\Document\DocumentContext;
use Sylius\Component\Core\Model\ProductImageInterface;

#[AsDocumentFieldContributor]
final class ImageContributor implements DocumentFieldContributorInterface
{
    public function getMapping(): array
    {
        return ['image' => ['type' => 'keyword', 'index' => false, 'doc_values' => false]];
    }

    public function contribute(DocumentContext $context, array $document): array
    {
        $product = $context->product;
        $image = $product->getImagesByType('main')->first() ?: $product->getImages()->first();

        return [...$document, 'image' => $image instanceof ProductImageInterface ? $image->getPath() : null];
    }
}
