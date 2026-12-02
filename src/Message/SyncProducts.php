<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Message;

/** Brings the documents of these products up to date in every index: indexed, or removed when no longer sellable. */
final class SyncProducts
{
    /** @param array<int, int> $productIds */
    public function __construct(public readonly array $productIds)
    {
    }
}
