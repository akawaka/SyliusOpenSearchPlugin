<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type;

use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Attribute\AsFacetType;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetDefinition;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use Symfony\Component\HttpFoundation\Request;

/**
 * A multi-select list of the values of a keyword field (e.g. the brands), with counters.
 * Several values of the block widen the results (OR), several blocks narrow them (AND).
 *
 * A subclass names the indexed field and the query string parameter; it is tagged with #[AsFacetType].
 */
abstract class AbstractTermsFacetType extends AbstractFacetType
{
    /** The indexed field holding the values: a "keyword" in the mapping of a document contributor. */
    abstract protected function getField(): string;

    /** The query string parameter holding the selected values, e.g. "brand" for ?brand[]=acme. */
    abstract protected function getParameter(): string;

    /** The text displayed for a value (the value itself by default). */
    protected function getValueLabel(string $value, string $localeCode): string
    {
        return $value;
    }

    public function readSelection(Request $request): mixed
    {
        $selected = $request->query->all()[$this->getParameter()] ?? [];

        return array_values(array_unique(array_filter(
            is_array($selected) ? $selected : [$selected],
            static fn (mixed $value): bool => is_string($value) && '' !== $value,
        )));
    }

    public function buildFilters(SearchCriteria $criteria): array
    {
        $selected = $criteria->selections[AsFacetType::of($this)->type] ?? [];

        return !is_array($selected) || [] === $selected ? [] : [AsFacetType::of($this)->type => ['terms' => [$this->getField() => $selected]]];
    }

    public function buildAggregation(FacetDefinition $facet): array
    {
        return ['values' => ['terms' => ['field' => $this->getField(), 'size' => $facet->limit]]];
    }

    public function parse(array $aggregation): array
    {
        return ['values' => Aggregation::getCounts(Aggregation::get($aggregation, 'values'))];
    }

    public function buildView(FacetViewContext $context): ?array
    {
        /** @var array<string, int> $counts */
        $counts = $context->facet['values'] ?? [];
        $selection = $context->criteria->selections[AsFacetType::of($this)->type] ?? [];
        $selection = is_array($selection) ? $selection : [];

        $values = [];
        foreach ($counts as $value => $count) {
            $selected = in_array((string) $value, $selection, true);
            $values[] = [
                'label' => $this->getValueLabel((string) $value, $context->localeCode),
                'count' => $count,
                'selected' => $selected,
                'query' => $this->queryString->toggle($context->query, $this->getParameter(), null, (string) $value, $selected),
            ];
        }

        if ([] === $values) {
            return null;
        }

        usort($values, static fn (array $a, array $b): int => [$b['count'], $a['label']] <=> [$a['count'], $b['label']]);

        return [
            'title' => $context->block->getTitle() ?? $this->translator->trans(AsFacetType::of($this)->label),
            'values' => $values,
        ];
    }
}
