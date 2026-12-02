<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type;

use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetDefinition;

/** Facets on the nested documents "options" and "attributes" of the index (a code, a value and counters per value). */
abstract class AbstractNestedFacetType extends AbstractFacetType
{
    /** "options" or "attributes". */
    abstract protected function getPath(): string;

    public function getFilterKey(FacetDefinition $facet): string
    {
        return $facet->type . ':' . $facet->code;
    }

    /**
     * @param array<string, array<int, string>> $selected the selected values by code
     *
     * @return array<string, array<string, mixed>>
     */
    protected function buildNestedFilters(string $type, array $selected): array
    {
        $path = $this->getPath();
        $filters = [];
        foreach ($selected as $code => $values) {
            $filters[$type . ':' . $code] = ['nested' => ['path' => $path, 'query' => ['bool' => ['filter' => [
                ['term' => [$path . '.code' => $code]],
                ['terms' => [$path . '.value' => $values]],
            ]]]]];
        }

        return $filters;
    }

    public function buildAggregation(FacetDefinition $facet): array
    {
        $path = $this->getPath();
        $values = ['terms' => ['field' => $path . '.value', 'size' => $facet->limit]];
        if ('options' === $path) {
            // The indexed label of the value, so no database access is needed to display it.
            $values['aggs'] = ['label' => ['terms' => ['field' => 'options.label', 'size' => 1]]];
        }

        return ['values' => [
            'nested' => ['path' => $path],
            'aggs' => ['code' => [
                'filter' => ['term' => [$path . '.code' => $facet->code]],
                'aggs' => ['values' => $values],
            ]],
        ]];
    }

    public function parse(array $aggregation): array
    {
        $values = [];
        foreach (Aggregation::getBuckets(Aggregation::get(Aggregation::get(Aggregation::get($aggregation, 'values'), 'code'), 'values')) as $bucket) {
            $value = Aggregation::toString($bucket['key'] ?? null);
            $labels = Aggregation::getBuckets($bucket['label'] ?? null);
            $values[] = [
                'value' => $value,
                'label' => Aggregation::toString($labels[0]['key'] ?? null, $value),
                'count' => Aggregation::toInt($bucket['doc_count'] ?? null) ?? 0,
            ];
        }

        return ['values' => $values];
    }

    /**
     * @param array<int, array<string, mixed>> $values
     *
     * @return array<int, array<string, mixed>>
     */
    protected function sortValues(array $values): array
    {
        usort($values, static fn (array $a, array $b): int => [$b['count'], $a['label']] <=> [$a['count'], $b['label']]);

        return $values;
    }
}
