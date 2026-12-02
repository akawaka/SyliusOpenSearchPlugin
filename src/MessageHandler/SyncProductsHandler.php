<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\MessageHandler;

use AKAWAKA\SyliusOpenSearchPlugin\Indexer\ProductSynchronizer;
use AKAWAKA\SyliusOpenSearchPlugin\Message\SyncProducts;

final class SyncProductsHandler
{
    public function __construct(private readonly ProductSynchronizer $synchronizer)
    {
    }

    public function __invoke(SyncProducts $message): void
    {
        $this->synchronizer->sync($message->productIds);
    }
}
