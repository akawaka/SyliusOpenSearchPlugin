<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Message;

/** Rebuilds the product indices, all of them or only one channel / locale. */
final class ReindexProducts
{
    public function __construct(
        public readonly ?string $channelCode = null,
        public readonly ?string $localeCode = null,
    ) {
    }
}
