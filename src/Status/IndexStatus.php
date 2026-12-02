<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Status;

final class IndexStatus
{
    public const SYNONYMS_UP_TO_DATE = 'up_to_date';

    public const SYNONYMS_OUTDATED = 'outdated';

    /** @param array<int, string> $indices real indices behind the alias */
    public function __construct(
        public readonly string $alias,
        public readonly string $channelCode,
        public readonly string $localeCode,
        public readonly array $indices,
        public readonly ?int $documents,
        public readonly ?string $synonyms,
    ) {
    }

    public function exists(): bool
    {
        return [] !== $this->indices;
    }
}
