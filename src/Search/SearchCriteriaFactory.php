<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search;

use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetDefinition;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetTypeRegistry;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\SortRegistry;
use Symfony\Component\HttpFoundation\Request;

/** Reads the search, listing and facet parameters of the query string. */
final class SearchCriteriaFactory
{
    /** @param array<int, int> $perPageOptions */
    public function __construct(
        private readonly int $perPage,
        private readonly FacetTypeRegistry $facetTypes,
        private readonly SortRegistry $sorts,
        private readonly array $perPageOptions = [],
    ) {
    }

    /** @param array<int, FacetDefinition> $facets */
    public function create(Request $request, string $channelCode, string $localeCode, array $facets, ?string $taxonScope = null): SearchCriteria
    {
        /** @var array<string, array<int, string>> $options */
        $options = $request->query->all('option');
        /** @var array<string, array<int, string>> $attributes */
        $attributes = $request->query->all('attribute');

        $selections = [];
        foreach ($this->facetTypes->all() as $type => $handler) {
            $selection = $handler->readSelection($request);
            if (null !== $selection) {
                $selections[$type] = $selection;
            }
        }

        return new SearchCriteria(
            $channelCode,
            $localeCode,
            $this->getString($request, 'q'),
            max(1, $request->query->getInt('page', 1)),
            $this->getPerPage($request),
            $this->sorts->resolve($this->getString($request, 'sort'), $taxonScope),
            array_values(array_filter($request->query->all('taxon'), 'is_string')),
            $this->toMinorUnits($this->getString($request, 'price_min')),
            $this->toMinorUnits($this->getString($request, 'price_max')),
            $request->query->getBoolean('in_stock'),
            $options,
            $attributes,
            $taxonScope,
            $facets,
            $selections,
        );
    }

    /** @return array<int, int> */
    public function getLimits(): array
    {
        $limits = array_values(array_unique([$this->perPage, ...$this->perPageOptions]));
        sort($limits);

        return $limits;
    }

    private function getPerPage(Request $request): int
    {
        $limit = $request->query->getInt('limit');

        return in_array($limit, $this->getLimits(), true) ? $limit : $this->perPage;
    }

    private function getString(Request $request, string $key, string $default = ''): string
    {
        // A non-scalar value (?q[]=x) makes Symfony answer with a 400 Bad Request.
        return (string) $request->query->get($key, $default);
    }

    private function toMinorUnits(string $amount): ?int
    {
        $amount = str_replace(',', '.', trim($amount));

        return is_numeric($amount) && (float) $amount >= 0 ? (int) round((float) $amount * 100) : null;
    }
}
