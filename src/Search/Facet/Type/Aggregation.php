<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type;

/** Safe readers for the aggregations of an OpenSearch response. */
final class Aggregation
{
    public static function get(mixed $value, string $key): mixed
    {
        return is_array($value) ? ($value[$key] ?? null) : null;
    }

    public static function toInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    public static function toString(mixed $value, string $default = ''): string
    {
        return is_scalar($value) ? (string) $value : $default;
    }

    /** @return array<int, array<string, mixed>> */
    public static function getBuckets(mixed $aggregation): array
    {
        $buckets = self::get($aggregation, 'buckets');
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

    /** @return array<string, int> bucket key => number of products */
    public static function getCounts(mixed $terms): array
    {
        $values = [];
        foreach (self::getBuckets($terms) as $bucket) {
            $values[self::toString($bucket['key'] ?? null)] = self::toInt($bucket['doc_count'] ?? null) ?? 0;
        }

        return $values;
    }
}
