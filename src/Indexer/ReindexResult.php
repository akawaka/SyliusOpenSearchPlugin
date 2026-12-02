<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Indexer;

final class ReindexResult
{
    /** @param array<int, string> $removedIndices */
    public function __construct(
        public readonly string $alias,
        public readonly string $index,
        public readonly int $documents,
        public readonly array $removedIndices,
    ) {
    }
}
