<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Synonym;

final class SynonymSyncResult
{
    public const UPDATED = 'updated';

    public const UNCHANGED = 'unchanged';

    public const MISSING = 'missing';

    /** @param array<int, string> $indices indices of the alias that were updated */
    public function __construct(
        public readonly string $alias,
        public readonly string $status,
        public readonly int $rules,
        public readonly array $indices = [],
    ) {
    }
}
