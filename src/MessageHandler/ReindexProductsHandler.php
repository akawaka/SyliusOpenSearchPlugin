<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\MessageHandler;

use AKAWAKA\SyliusOpenSearchPlugin\Indexer\ProductReindexer;
use AKAWAKA\SyliusOpenSearchPlugin\Message\ReindexProducts;

final class ReindexProductsHandler
{
    public function __construct(private readonly ProductReindexer $reindexer)
    {
    }

    public function __invoke(ReindexProducts $message): void
    {
        $this->reindexer->reindex($message->channelCode, $message->localeCode);
    }
}
