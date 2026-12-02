<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor;

use AKAWAKA\SyliusOpenSearchPlugin\Document\DocumentContext;

/**
 * One link of the chain building the product documents.
 *
 * Tag the class with #[AsDocumentFieldContributor] to register it. A contributor declares
 * the mapping of the fields it owns and fills their value in the document.
 */
interface DocumentFieldContributorInterface
{
    /**
     * Mapping of the fields owned by this contributor (field name => OpenSearch mapping).
     * The index uses "dynamic: strict": a field that is not declared here cannot be indexed.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getMapping(): array;

    /**
     * @param array<string, mixed> $document what the previous links of the chain built
     *
     * @return array<string, mixed> the document, enriched with the fields of this contributor
     */
    public function contribute(DocumentContext $context, array $document): array;
}
