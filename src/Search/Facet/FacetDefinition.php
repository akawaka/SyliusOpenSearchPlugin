<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Facet;

/** A facet to compute: its type (see FacetTypeRegistry), the option / attribute it is about and how many values to keep. */
final class FacetDefinition
{
    // The built-in types; other types come from classes tagged with #[AsFacetType].
    public const TYPE_TAXON = 'taxon';

    public const TYPE_PRICE = 'price';

    public const TYPE_STOCK = 'stock';

    public const TYPE_OPTION = 'option';

    public const TYPE_ATTRIBUTE = 'attribute';

    /**
     * @param string                $key     unique among the facets of one request, names the aggregation
     * @param ?string               $code    option or attribute code
     * @param array<int, string>    $include taxon facet: the only taxon codes worth counting (none = the most frequent ones)
     */
    public function __construct(
        public readonly string $key,
        public readonly string $type,
        public readonly ?string $code = null,
        public readonly int $limit = 20,
        public readonly array $include = [],
    ) {
    }
}
