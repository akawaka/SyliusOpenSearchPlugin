<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor;

use AKAWAKA\SyliusOpenSearchPlugin\Document\Attribute\AsDocumentFieldContributor;
use AKAWAKA\SyliusOpenSearchPlugin\Document\DocumentContext;
use Sylius\Component\Product\Model\ProductAttributeValueInterface;

#[AsDocumentFieldContributor]
final class AttributeContributor implements DocumentFieldContributorInterface
{
    public function getMapping(): array
    {
        return [
            'attributes' => [
                'type' => 'nested',
                'properties' => [
                    'code' => ['type' => 'keyword'],
                    'name' => ['type' => 'keyword'],
                    'value' => ['type' => 'keyword', 'ignore_above' => 256],
                ],
            ],
        ];
    }

    public function contribute(DocumentContext $context, array $document): array
    {
        $fallback = $context->channel->getDefaultLocale()?->getCode() ?? $context->localeCode;
        $attributes = [];

        foreach ($context->product->getAttributesByLocale($context->localeCode, $fallback) as $attributeValue) {
            /** @var ProductAttributeValueInterface $attributeValue */
            $code = $attributeValue->getCode();
            if (null === $code) {
                continue;
            }

            foreach ($this->normalizeValue($attributeValue->getValue()) as $value) {
                $attributes[] = ['code' => $code, 'name' => (string) $attributeValue->getName(), 'value' => $value];
            }
        }

        return [...$document, 'attributes' => $attributes];
    }

    /** @return array<int, string> */
    private function normalizeValue(mixed $value): array
    {
        return match (true) {
            null === $value => [],
            $value instanceof \DateTimeInterface => [$value->format(\DATE_ATOM)],
            \is_bool($value) => [$value ? 'true' : 'false'],
            \is_array($value) => array_values(array_filter(array_map(
                static fn (mixed $item): ?string => \is_scalar($item) ? (string) $item : null,
                $value,
            ), static fn (?string $item): bool => null !== $item && '' !== $item)),
            \is_scalar($value) => '' === (string) $value ? [] : [(string) $value],
            default => [],
        };
    }
}
