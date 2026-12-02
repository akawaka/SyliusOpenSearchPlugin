<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor;

use AKAWAKA\SyliusOpenSearchPlugin\Document\Attribute\AsDocumentFieldContributor;
use AKAWAKA\SyliusOpenSearchPlugin\Document\DocumentContext;
use AKAWAKA\SyliusOpenSearchPlugin\Index\Mapping;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Taxonomy\Model\TaxonInterface;

#[AsDocumentFieldContributor]
final class TaxonContributor implements DocumentFieldContributorInterface
{
    public function getMapping(): array
    {
        return [
            'main_taxon' => ['type' => 'keyword'],
            'taxons' => ['type' => 'keyword'],
            'taxon_names' => Mapping::text(),
            'taxon_positions' => [
                'type' => 'nested',
                'properties' => [
                    'taxon' => ['type' => 'keyword'],
                    'position' => ['type' => 'integer'],
                ],
            ],
        ];
    }

    public function contribute(DocumentContext $context, array $document): array
    {
        $taxons = $this->getTaxons($context->product, $context->localeCode);

        return [
            ...$document,
            'main_taxon' => $context->product->getMainTaxon()?->getCode(),
            'taxons' => $taxons['codes'],
            'taxon_names' => $taxons['names'],
            'taxon_positions' => $this->getTaxonPositions($context->product),
        ];
    }

    /** @return array{codes: array<int, string>, names: array<int, string>} */
    private function getTaxons(ProductInterface $product, string $localeCode): array
    {
        $codes = [];
        $names = [];

        foreach ($product->getTaxons() as $taxon) {
            /** @var array<int, TaxonInterface> $lineage */
            $lineage = [...$taxon->getAncestors()->toArray(), $taxon];
            foreach ($lineage as $item) {
                if (null !== $item->getCode()) {
                    $codes[$item->getCode()] = $item->getCode();
                    $name = $item->getTranslation($localeCode)->getName();
                    if (null !== $name) {
                        $names[$item->getCode()] = $name;
                    }
                }
            }
        }

        return ['codes' => array_values($codes), 'names' => array_values($names)];
    }

    /**
     * Position of the product inside each of its own taxons (the order of the taxon page).
     *
     * @return array<int, array{taxon: string, position: int}>
     */
    private function getTaxonPositions(ProductInterface $product): array
    {
        $positions = [];
        foreach ($product->getProductTaxons() as $productTaxon) {
            $code = $productTaxon->getTaxon()?->getCode();
            if (null !== $code) {
                $positions[] = ['taxon' => $code, 'position' => (int) $productTaxon->getPosition()];
            }
        }

        return $positions;
    }
}
