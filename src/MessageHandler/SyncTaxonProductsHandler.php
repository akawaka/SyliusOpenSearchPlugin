<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\MessageHandler;

use AKAWAKA\SyliusOpenSearchPlugin\Indexer\ProductSynchronizer;
use AKAWAKA\SyliusOpenSearchPlugin\Message\SyncTaxonProducts;

final class SyncTaxonProductsHandler
{
    public function __construct(private readonly ProductSynchronizer $synchronizer)
    {
    }

    public function __invoke(SyncTaxonProducts $message): void
    {
        $this->synchronizer->syncTaxon($message->taxonId);
    }
}
