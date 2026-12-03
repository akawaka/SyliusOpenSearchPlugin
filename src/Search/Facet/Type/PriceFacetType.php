<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type;

use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Attribute\AsFacetType;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetDefinition;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;

#[AsFacetType(type: FacetDefinition::TYPE_PRICE, label: 'akawaka_sylius_open_search.facet.type.price', limit: false, priority: 90)]
final class PriceFacetType extends AbstractFacetType
{
    public function buildFilters(SearchCriteria $criteria): array
    {
        // The price of the variant displayed on the product card, so that the results match what the visitor sees.
        $prices = [];
        if (null !== $criteria->priceMin) {
            $prices[] = ['range' => ['price' => ['gte' => $criteria->priceMin]]];
        }
        if (null !== $criteria->priceMax) {
            $prices[] = ['range' => ['price' => ['lte' => $criteria->priceMax]]];
        }

        return [] === $prices ? [] : [FacetDefinition::TYPE_PRICE => ['bool' => ['filter' => $prices]]];
    }

    public function buildAggregation(FacetDefinition $facet): array
    {
        return [
            'min' => ['min' => ['field' => 'price']],
            'max' => ['max' => ['field' => 'price']],
        ];
    }

    public function parse(array $aggregation): array
    {
        return [
            'min' => Aggregation::toInt(Aggregation::get(Aggregation::get($aggregation, 'min'), 'value')),
            'max' => Aggregation::toInt(Aggregation::get(Aggregation::get($aggregation, 'max'), 'value')),
        ];
    }

    public function buildView(FacetViewContext $context): ?array
    {
        $min = $context->facet['min'] ?? null;
        $max = $context->facet['max'] ?? null;
        if (!is_int($min) || !is_int($max)) {
            return null;
        }

        $query = $context->query;

        return [
            'template' => '@AKAWAKASyliusOpenSearchPlugin/shop/shared/facets/price.html.twig',
            'title' => $this->getTitle($context->block, 'akawaka_sylius_open_search.ui.price'),
            'min' => $min / 100,
            'max' => $max / 100,
            'selected_min' => is_scalar($query['price_min'] ?? null) ? (string) $query['price_min'] : '',
            'selected_max' => is_scalar($query['price_max'] ?? null) ? (string) $query['price_max'] : '',
            'hidden' => $this->queryString->flatten(array_diff_key($query, ['price_min' => 1, 'price_max' => 1, 'page' => 1])),
        ];
    }
}
