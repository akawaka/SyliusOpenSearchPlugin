<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Facet;

/** A facet to compute: its type, the option / attribute it is about and how many values to keep. */
final class FacetDefinition
{
    public const TYPE_TAXON = 'taxon';

    public const TYPE_PRICE = 'price';

    public const TYPE_STOCK = 'stock';

    public const TYPE_OPTION = 'option';

    public const TYPE_ATTRIBUTE = 'attribute';

    public const TYPES = [
        self::TYPE_TAXON,
        self::TYPE_PRICE,
        self::TYPE_STOCK,
        self::TYPE_OPTION,
        self::TYPE_ATTRIBUTE,
    ];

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
        if (!in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException(sprintf('Unknown facet type "%s".', $type));
        }
    }

    /** The name of the filter this facet is responsible for: its own selection never narrows its own counts. */
    public function getFilterKey(): string
    {
        return match ($this->type) {
            self::TYPE_OPTION, self::TYPE_ATTRIBUTE => $this->type . ':' . $this->code,
            default => $this->type,
        };
    }
}
