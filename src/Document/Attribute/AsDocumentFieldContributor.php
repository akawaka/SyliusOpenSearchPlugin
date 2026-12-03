<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Document\Attribute;

/**
 * Registers a class implementing DocumentFieldContributorInterface in the chain
 * that builds the mapping and the documents of the product index.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class AsDocumentFieldContributor
{
    public const TAG = 'akawaka_sylius_open_search.document_contributor';

    /**
     * @param int                  $priority    Higher priorities run first.
     * @param array<string, float> $searchBoost Fields to search, with their boost, e.g. ['brand' => 3.0].
     *                                          The "search.fields" configuration overrides them (0 removes a field).
     */
    public function __construct(
        public readonly int $priority = 0,
        public readonly array $searchBoost = [],
    ) {
    }
}
