<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search;

use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetDefinition;

final class SearchCriteria
{
    public const SORT_RELEVANCE = 'relevance';

    public const SORT_NEWEST = 'newest';

    public const SORT_NAME_ASC = 'name_asc';

    public const SORT_NAME_DESC = 'name_desc';

    public const SORT_PRICE_ASC = 'price_asc';

    public const SORT_PRICE_DESC = 'price_desc';

    /** Order of the products inside the taxon: only meaningful with a taxon scope. */
    public const SORT_POSITION = 'position';

    public const SORTS = [
        self::SORT_RELEVANCE,
        self::SORT_NEWEST,
        self::SORT_NAME_ASC,
        self::SORT_NAME_DESC,
        self::SORT_PRICE_ASC,
        self::SORT_PRICE_DESC,
    ];

    /** Sorts of a taxon page: the ones of the search page and the position inside the taxon. */
    public const TAXON_SORTS = [
        self::SORT_POSITION,
        self::SORT_NEWEST,
        self::SORT_NAME_ASC,
        self::SORT_NAME_DESC,
        self::SORT_PRICE_ASC,
        self::SORT_PRICE_DESC,
    ];

    /** OpenSearch refuses to page beyond index.max_result_window (10 000 by default). */
    private const MAX_RESULT_WINDOW = 10000;

    private const MAX_PER_PAGE = 100;

    public readonly string $query;

    public readonly int $page;

    public readonly int $perPage;

    public readonly string $sort;

    /** @var array<int, string> */
    public readonly array $taxons;

    /** @var array<string, array<int, string>> */
    public readonly array $options;

    /** @var array<string, array<int, string>> */
    public readonly array $attributes;

    /**
     * @param array<int, string> $taxons    taxon codes (a product matches if it belongs to any of them)
     * @param ?int               $priceMin  minor units (cents)
     * @param ?int               $priceMax  minor units (cents)
     * @param array<string, array<int, string>> $options    selected option value codes by option code (any value of an option, all the options)
     * @param array<string, array<int, string>> $attributes selected attribute values by attribute code (same rule)
     * @param ?string            $taxonScope taxon code every product must belong to (taxon page), its sub-taxons included
     * @param array<int, FacetDefinition> $facets facets to compute
     * @param array<string, mixed> $selections selections of the other facet types, by type (see FacetTypeInterface::readSelection())
     */
    public function __construct(
        public readonly string $channelCode,
        public readonly string $localeCode,
        string $query = '',
        int $page = 1,
        int $perPage = 12,
        string $sort = self::SORT_RELEVANCE,
        array $taxons = [],
        public readonly ?int $priceMin = null,
        public readonly ?int $priceMax = null,
        public readonly bool $inStockOnly = false,
        array $options = [],
        array $attributes = [],
        public readonly ?string $taxonScope = null,
        public readonly array $facets = [],
        public readonly array $selections = [],
    ) {
        $this->query = trim($query);
        $this->perPage = max(1, min($perPage, self::MAX_PER_PAGE));
        $this->page = max(1, min($page, intdiv(self::MAX_RESULT_WINDOW, $this->perPage)));
        $this->sort = match (true) {
            self::SORT_POSITION === $sort => null === $taxonScope ? self::SORT_RELEVANCE : self::SORT_POSITION,
            in_array($sort, self::SORTS, true) => $sort,
            default => self::SORT_RELEVANCE,
        };
        $this->options = self::cleanSelection($options);
        $this->attributes = self::cleanSelection($attributes);
        $this->taxons = array_values(array_unique(array_filter($taxons, static fn (string $code): bool => '' !== $code)));
    }

    public function getFrom(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    /**
     * @param array<mixed> $selection
     *
     * @return array<string, array<int, string>>
     */
    private static function cleanSelection(array $selection): array
    {
        $clean = [];
        foreach ($selection as $code => $values) {
            $values = array_values(array_unique(array_filter(
                is_array($values) ? $values : [$values],
                static fn (mixed $value): bool => is_string($value) && '' !== $value,
            )));
            if ('' !== (string) $code && [] !== $values) {
                $clean[(string) $code] = $values;
            }
        }

        return $clean;
    }
}
