<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Facet;

/** Turns the aggregations of an OpenSearch response into plain arrays (see {@see \AKAWAKA\SyliusOpenSearchPlugin\Search\SearchResult}). */
final class FacetResultParser
{
    /**
     * @param array<int, FacetDefinition> $facets
     * @param array<string, mixed>        $aggregations
     *
     * @return array<string, array<string, mixed>>
     */
    public function parse(array $facets, array $aggregations): array
    {
        $parsed = [];
        foreach ($facets as $facet) {
            $aggregation = $aggregations['facet_' . $facet->key] ?? [];
            $parsed[$facet->key] = match ($facet->type) {
                FacetDefinition::TYPE_TAXON => ['values' => $this->parseTaxons($this->get($aggregation, 'values'))],
                FacetDefinition::TYPE_PRICE => [
                    'min' => $this->toInt($this->get($this->get($aggregation, 'min'), 'value')),
                    'max' => $this->toInt($this->get($this->get($aggregation, 'max'), 'value')),
                ],
                FacetDefinition::TYPE_STOCK => ['count' => $this->toInt($this->get($this->get($aggregation, 'in_stock'), 'doc_count')) ?? 0],
                default => ['values' => $this->parseNested($this->get($this->get($this->get($aggregation, 'values'), 'code'), 'values'))],
            };
        }

        return $parsed;
    }

    /** @return array<string, int> */
    private function parseTaxons(mixed $terms): array
    {
        $values = [];
        foreach ($this->getBuckets($terms) as $bucket) {
            $values[$this->toString($bucket['key'] ?? null)] = $this->toInt($bucket['doc_count'] ?? null) ?? 0;
        }

        return $values;
    }

    /** @return array<int, array{value: string, label: string, count: int}> */
    private function parseNested(mixed $terms): array
    {
        $values = [];
        foreach ($this->getBuckets($terms) as $bucket) {
            $value = $this->toString($bucket['key'] ?? null);
            $labels = $this->getBuckets($bucket['label'] ?? null);
            $values[] = [
                'value' => $value,
                'label' => $this->toString($labels[0]['key'] ?? null, $value),
                'count' => $this->toInt($bucket['doc_count'] ?? null) ?? 0,
            ];
        }

        return $values;
    }

    /** @return array<int, array<string, mixed>> */
    private function getBuckets(mixed $aggregation): array
    {
        $buckets = $this->get($aggregation, 'buckets');
        if (!is_array($buckets)) {
            return [];
        }

        $list = [];
        foreach ($buckets as $bucket) {
            if (is_array($bucket)) {
                $list[] = array_combine(array_map('strval', array_keys($bucket)), $bucket);
            }
        }

        return $list;
    }

    private function get(mixed $value, string $key): mixed
    {
        return is_array($value) ? ($value[$key] ?? null) : null;
    }

    private function toInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private function toString(mixed $value, string $default = ''): string
    {
        return is_scalar($value) ? (string) $value : $default;
    }
}
