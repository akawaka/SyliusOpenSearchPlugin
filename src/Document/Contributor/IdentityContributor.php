<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor;

use AKAWAKA\SyliusOpenSearchPlugin\Document\Attribute\AsDocumentFieldContributor;
use AKAWAKA\SyliusOpenSearchPlugin\Document\DocumentContext;

#[AsDocumentFieldContributor]
final class IdentityContributor implements DocumentFieldContributorInterface
{
    public function getMapping(): array
    {
        return [
            'id' => ['type' => 'long'],
            'code' => ['type' => 'keyword'],
            'slug' => ['type' => 'keyword'],
            'enabled' => ['type' => 'boolean'],
            'created_at' => ['type' => 'date'],
            'updated_at' => ['type' => 'date'],
        ];
    }

    public function contribute(DocumentContext $context, array $document): array
    {
        $product = $context->product;

        return [
            ...$document,
            'id' => $product->getId(),
            'code' => $product->getCode(),
            'slug' => $context->translation->getSlug(),
            'enabled' => $product->isEnabled(),
            'created_at' => $product->getCreatedAt()?->format(\DATE_ATOM),
            'updated_at' => $product->getUpdatedAt()?->format(\DATE_ATOM),
        ];
    }
}
