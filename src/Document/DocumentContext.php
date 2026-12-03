<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Document;

use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Model\ProductTranslationInterface;
use Sylius\Component\Core\Model\ProductVariantInterface;

/** What a contributor knows about the document being built. */
final class DocumentContext
{
    /** @param array<int, ProductVariantInterface> $variants enabled variants of the product */
    public function __construct(
        public readonly ProductInterface $product,
        public readonly ChannelInterface $channel,
        public readonly string $localeCode,
        public readonly ProductTranslationInterface $translation,
        public readonly array $variants,
    ) {
    }

    public static function create(ProductInterface $product, ChannelInterface $channel, string $localeCode): self
    {
        /** @var ProductTranslationInterface $translation */
        $translation = $product->getTranslation($localeCode);

        /** @var array<int, ProductVariantInterface> $variants */
        $variants = array_values($product->getEnabledVariants()->toArray());

        return new self($product, $channel, $localeCode, $translation, $variants);
    }
}
