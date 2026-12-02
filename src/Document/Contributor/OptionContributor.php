<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor;

use AKAWAKA\SyliusOpenSearchPlugin\Document\Attribute\AsDocumentFieldContributor;
use AKAWAKA\SyliusOpenSearchPlugin\Document\DocumentContext;

#[AsDocumentFieldContributor]
final class OptionContributor implements DocumentFieldContributorInterface
{
    public function getMapping(): array
    {
        return [
            'options' => [
                'type' => 'nested',
                'properties' => [
                    'code' => ['type' => 'keyword'],
                    'value' => ['type' => 'keyword'],
                    'label' => ['type' => 'keyword'],
                ],
            ],
        ];
    }

    public function contribute(DocumentContext $context, array $document): array
    {
        $options = [];

        foreach ($context->variants as $variant) {
            foreach ($variant->getOptionValues() as $optionValue) {
                $optionCode = $optionValue->getOptionCode();
                $valueCode = $optionValue->getCode();
                if (null === $optionCode || null === $valueCode) {
                    continue;
                }

                $options[$optionCode . ':' . $valueCode] = [
                    'code' => $optionCode,
                    'value' => $valueCode,
                    'label' => (string) $optionValue->getTranslation($context->localeCode)->getValue(),
                ];
            }
        }

        return [...$document, 'options' => array_values($options)];
    }
}
