<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Message;

/** A taxon changed: its products (and those of its descendants) carry its name in the index. */
final class SyncTaxonProducts
{
    public function __construct(public readonly int $taxonId)
    {
    }
}
