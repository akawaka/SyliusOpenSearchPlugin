<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search;

final class SuggestResult
{
    /**
     * @param array<int, int>    $productIds best matching product ids
     * @param array<int, string> $terms      completed search terms
     */
    public function __construct(
        public readonly array $productIds,
        public readonly array $terms,
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->productIds && [] === $this->terms;
    }
}
