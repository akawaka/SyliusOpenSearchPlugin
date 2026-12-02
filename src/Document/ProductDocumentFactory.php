<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Document;

use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\ProductImageInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Model\ProductTranslationInterface;
use Sylius\Component\Core\Model\ProductVariantInterface;
use Sylius\Component\Product\Model\ProductAttributeValueInterface;
use Sylius\Component\Taxonomy\Model\TaxonInterface;

final class ProductDocumentFactory implements ProductDocumentFactoryInterface
{
    public function create(ProductInterface $product, ChannelInterface $channel, string $localeCode): array
    {
        /** @var ProductTranslationInterface $translation */
        $translation = $product->getTranslation($localeCode);
        $name = (string) $translation->getName();

        /** @var array<int, ProductVariantInterface> $variants */
        $variants = array_values($product->getEnabledVariants()->toArray());
        [$priceMin, $priceMax] = $this->getPriceRange($variants, $channel);

        $taxons = $this->getTaxons($product, $localeCode);

        return [
            'id' => $product->getId(),
            'code' => $product->getCode(),
            'slug' => $translation->getSlug(),
            'enabled' => $product->isEnabled(),
            'created_at' => $product->getCreatedAt()?->format(\DATE_ATOM),
            'updated_at' => $product->getUpdatedAt()?->format(\DATE_ATOM),
            'name' => $name,
            'suggest' => ['input' => $this->getSuggestInputs($name)],
            'sku' => array_values(array_filter(array_map(
                static fn (ProductVariantInterface $variant): ?string => $variant->getCode(),
                $variants,
            ))),
            'description' => $this->plainText($translation->getDescription()),
            'short_description' => $this->plainText($translation->getShortDescription()),
            'main_taxon' => $product->getMainTaxon()?->getCode(),
            'taxons' => $taxons['codes'],
            'taxon_names' => $taxons['names'],
            'taxon_positions' => $this->getTaxonPositions($product),
            'attributes' => $this->getAttributes($product, $channel, $localeCode),
            'options' => $this->getOptions($variants, $localeCode),
            'price_min' => $priceMin,
            'price_max' => $priceMax,
            'in_stock' => $this->isInStock($variants),
            'image' => $this->getImagePath($product),
        ];
    }

    /**
     * "red cotton shirt" => ["red cotton shirt", "cotton shirt", "shirt"], so that a
     * prefix of any word of the name can be completed.
     *
     * @return array<int, string>
     */
    private function getSuggestInputs(string $name): array
    {
        $words = preg_split('/\s+/u', trim($name), -1, \PREG_SPLIT_NO_EMPTY);
        if (false === $words) {
            return [];
        }

        $inputs = [];
        for ($i = 0, $count = count($words); $i < $count; ++$i) {
            $inputs[] = implode(' ', array_slice($words, $i));
        }

        return $inputs;
    }

    /**
     * @param array<int, ProductVariantInterface> $variants
     *
     * @return array{0: ?int, 1: ?int}
     */
    private function getPriceRange(array $variants, ChannelInterface $channel): array
    {
        $prices = [];
        foreach ($variants as $variant) {
            $price = $variant->getChannelPricingForChannel($channel)?->getPrice();
            if (null !== $price) {
                $prices[] = $price;
            }
        }

        return [] === $prices ? [null, null] : [min($prices), max($prices)];
    }

    /** @param array<int, ProductVariantInterface> $variants */
    private function isInStock(array $variants): bool
    {
        foreach ($variants as $variant) {
            if ($variant->isInStock()) {
                return true;
            }
        }

        return false;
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

    /** @return array<int, array{code: string, name: string, value: string}> */
    private function getAttributes(ProductInterface $product, ChannelInterface $channel, string $localeCode): array
    {
        $fallback = $channel->getDefaultLocale()?->getCode() ?? $localeCode;
        $attributes = [];

        foreach ($product->getAttributesByLocale($localeCode, $fallback) as $attributeValue) {
            /** @var ProductAttributeValueInterface $attributeValue */
            $code = $attributeValue->getCode();
            if (null === $code) {
                continue;
            }

            foreach ($this->normalizeValue($attributeValue->getValue()) as $value) {
                $attributes[] = ['code' => $code, 'name' => (string) $attributeValue->getName(), 'value' => $value];
            }
        }

        return $attributes;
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

    /**
     * @param array<int, ProductVariantInterface> $variants
     *
     * @return array<int, array{code: string, value: string, label: string}>
     */
    private function getOptions(array $variants, string $localeCode): array
    {
        $options = [];

        foreach ($variants as $variant) {
            foreach ($variant->getOptionValues() as $optionValue) {
                $optionCode = $optionValue->getOptionCode();
                $valueCode = $optionValue->getCode();
                if (null === $optionCode || null === $valueCode) {
                    continue;
                }

                $options[$optionCode . ':' . $valueCode] = [
                    'code' => $optionCode,
                    'value' => $valueCode,
                    'label' => (string) $optionValue->getTranslation($localeCode)->getValue(),
                ];
            }
        }

        return array_values($options);
    }

    private function getImagePath(ProductInterface $product): ?string
    {
        $image = $product->getImagesByType('main')->first() ?: $product->getImages()->first();

        return $image instanceof ProductImageInterface ? $image->getPath() : null;
    }

    private function plainText(?string $html): ?string
    {
        return null === $html ? null : trim(strip_tags($html));
    }
}
