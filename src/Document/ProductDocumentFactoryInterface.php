<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Document;

use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\ProductInterface;

interface ProductDocumentFactoryInterface
{
    /** @return array<string, mixed> */
    public function create(ProductInterface $product, ChannelInterface $channel, string $localeCode): array;
}
