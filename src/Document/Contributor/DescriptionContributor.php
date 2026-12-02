<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor;

use AKAWAKA\SyliusOpenSearchPlugin\Document\Attribute\AsDocumentFieldContributor;
use AKAWAKA\SyliusOpenSearchPlugin\Document\DocumentContext;
use AKAWAKA\SyliusOpenSearchPlugin\Index\Mapping;

#[AsDocumentFieldContributor(searchBoost: ['short_description' => 2.0, 'description' => 1.0])]
final class DescriptionContributor implements DocumentFieldContributorInterface
{
    public function getMapping(): array
    {
        return [
            'description' => Mapping::text(),
            'short_description' => Mapping::text(),
        ];
    }

    public function contribute(DocumentContext $context, array $document): array
    {
        return [
            ...$document,
            'description' => $this->plainText($context->translation->getDescription()),
            'short_description' => $this->plainText($context->translation->getShortDescription()),
        ];
    }

    private function plainText(?string $html): ?string
    {
        return null === $html ? null : trim(strip_tags($html));
    }
}
