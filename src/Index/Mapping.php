<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Index;

/** Building blocks for the mapping returned by the contributors. */
final class Mapping
{
    /**
     * Full text, analysed for the locale of the index (stemming, accents, synonyms when searching).
     *
     * @return array<string, mixed>
     */
    public static function text(): array
    {
        return ['type' => 'text', 'analyzer' => 'text_index', 'search_analyzer' => 'text_search'];
    }

    /**
     * Exact value, lowercase and without accents.
     *
     * @return array<string, mixed>
     */
    public static function normalizedKeyword(): array
    {
        return ['type' => 'keyword', 'normalizer' => 'lowercase_normalizer'];
    }
}
