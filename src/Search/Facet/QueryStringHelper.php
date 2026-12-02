<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Facet;

/** Builds the query strings the links and forms of the facets lead to. */
final class QueryStringHelper
{
    /**
     * The query string obtained by (un)selecting a value: the page is reset, the other choices stay.
     *
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>
     */
    public function toggle(array $query, string $parameter, ?string $code, string $value, bool $selected, bool $multiple = true): array
    {
        unset($query['page']);

        if (!$multiple) {
            if ($selected) {
                unset($query[$parameter]);
            } else {
                $query[$parameter] = $value;
            }

            return $query;
        }

        $selection = $query[$parameter] ?? [];
        $current = null === $code ? $selection : (is_array($selection) ? ($selection[$code] ?? []) : []);
        $current = array_values(array_filter(is_array($current) ? $current : [$current], 'is_string'));
        $current = $selected ? array_values(array_diff($current, [$value])) : [...$current, $value];

        if (null === $code) {
            $query[$parameter] = $current;
        } else {
            $query[$parameter] = is_array($query[$parameter] ?? null) ? $query[$parameter] : [];
            $query[$parameter][$code] = $current;
        }

        return $this->clean($query);
    }

    /**
     * The query string as a list of form fields, to keep it when a small form is submitted.
     *
     * @param array<int|string, mixed> $query
     *
     * @return array<int, array{name: string, value: string}>
     */
    public function flatten(array $query, string $prefix = ''): array
    {
        $fields = [];
        foreach ($query as $key => $value) {
            $name = '' === $prefix ? (string) $key : sprintf('%s[%s]', $prefix, is_int($key) ? '' : $key);
            if (is_array($value)) {
                array_push($fields, ...$this->flatten($value, $name));
            } elseif (is_scalar($value)) {
                $fields[] = ['name' => $name, 'value' => (string) $value];
            }
        }

        return $fields;
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>
     */
    private function clean(array $query): array
    {
        foreach ($query as $key => $value) {
            if (is_array($value)) {
                $query[$key] = $this->clean($value);
                if ([] === $query[$key]) {
                    unset($query[$key]);
                }
            }
        }

        return $query;
    }
}
