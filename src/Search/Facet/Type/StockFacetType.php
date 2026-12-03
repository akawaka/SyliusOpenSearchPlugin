<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type;

use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Attribute\AsFacetType;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetDefinition;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;

#[AsFacetType(type: FacetDefinition::TYPE_STOCK, label: 'akawaka_sylius_open_search.facet.type.stock', limit: false, priority: 80)]
final class StockFacetType extends AbstractFacetType
{
    public function buildFilters(SearchCriteria $criteria): array
    {
        return $criteria->inStockOnly ? [FacetDefinition::TYPE_STOCK => ['term' => ['in_stock' => true]]] : [];
    }

    public function buildAggregation(FacetDefinition $facet): array
    {
        return ['in_stock' => ['filter' => ['term' => ['in_stock' => true]]]];
    }

    public function parse(array $aggregation): array
    {
        return ['count' => Aggregation::toInt(Aggregation::get(Aggregation::get($aggregation, 'in_stock'), 'doc_count')) ?? 0];
    }

    public function buildView(FacetViewContext $context): ?array
    {
        $count = $context->facet['count'] ?? 0;
        if (0 === $count && !$context->criteria->inStockOnly) {
            return null;
        }

        return [
            'title' => $this->getTitle($context->block, 'akawaka_sylius_open_search.ui.availability'),
            'values' => [[
                'label' => $this->translator->trans('akawaka_sylius_open_search.ui.in_stock_only', [], 'akawaka_sylius_open_search'),
                'count' => $count,
                'selected' => $context->criteria->inStockOnly,
                'query' => $this->queryString->toggle($context->query, 'in_stock', null, '1', $context->criteria->inStockOnly, false),
            ]],
        ];
    }
}
