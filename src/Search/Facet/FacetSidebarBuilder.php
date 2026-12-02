<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Facet;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlock;
use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlockInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Repository\FacetBlockRepositoryInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchResult;
use Sylius\Component\Product\Model\ProductAttributeInterface;
use Sylius\Component\Product\Model\ProductOptionInterface;
use Sylius\Component\Taxonomy\Model\TaxonInterface;
use Sylius\Resource\Doctrine\Persistence\RepositoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Chooses the facet blocks of a page, tells OpenSearch what to count and, once the answer is known,
 * prepares what the templates display: titles, values, counts and the query string each link leads to.
 */
final class FacetSidebarBuilder
{
    /**
     * @param RepositoryInterface<TaxonInterface>           $taxonRepository
     * @param RepositoryInterface<ProductOptionInterface>    $optionRepository
     * @param RepositoryInterface<ProductAttributeInterface> $attributeRepository
     */
    public function __construct(
        private readonly FacetBlockRepositoryInterface $blockRepository,
        private readonly RepositoryInterface $taxonRepository,
        private readonly RepositoryInterface $optionRepository,
        private readonly RepositoryInterface $attributeRepository,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * The blocks configured for the taxon (or the default ones), else a sensible built-in set.
     *
     * @return array<int, FacetBlockInterface>
     */
    public function getBlocks(?TaxonInterface $taxon): array
    {
        $blocks = $this->blockRepository->findForTaxon($taxon);
        if ([] !== $blocks || [] !== $this->blockRepository->findByScope(null)) {
            return $blocks;
        }

        $blocks = [];
        foreach ([FacetDefinition::TYPE_TAXON, FacetDefinition::TYPE_PRICE, FacetDefinition::TYPE_STOCK] as $type) {
            $block = new FacetBlock();
            $block->setType($type);
            $blocks[] = $block;
        }

        return $blocks;
    }

    /**
     * @param array<int, FacetBlockInterface> $blocks
     *
     * @return array<int, FacetDefinition> indexed like the blocks
     */
    public function getDefinitions(array $blocks, ?TaxonInterface $scope): array
    {
        $definitions = [];
        foreach (array_values($blocks) as $index => $block) {
            $type = (string) $block->getType();
            $definitions[$index] = new FacetDefinition(
                (string) $index,
                $type,
                FacetDefinition::TYPE_OPTION === $type ? $block->getOptionCode() : (FacetDefinition::TYPE_ATTRIBUTE === $type ? $block->getAttributeCode() : null),
                $block->getLimit(),
                FacetDefinition::TYPE_TAXON === $type && null !== $scope ? array_map(
                    static fn (TaxonInterface $taxon): string => (string) $taxon->getCode(),
                    $this->getNavigableTaxons($scope, $block->getMode()),
                ) : [],
            );
        }

        return $definitions;
    }

    /**
     * @param array<int, FacetBlockInterface> $blocks
     * @param array<string, mixed>            $query  the current query string
     *
     * @return array<int, array<string, mixed>> one entry per block that has something to show
     */
    public function buildViews(array $blocks, SearchResult $result, SearchCriteria $criteria, array $query, ?TaxonInterface $scope, string $localeCode): array
    {
        $views = [];
        foreach (array_values($blocks) as $index => $block) {
            $facet = $result->facets[(string) $index] ?? null;
            if (null === $facet) {
                continue;
            }

            $view = match ($block->getType()) {
                FacetDefinition::TYPE_TAXON => $this->buildTaxonView($block, $facet, $criteria, $query, $scope),
                FacetDefinition::TYPE_PRICE => $this->buildPriceView($facet, $criteria, $query),
                FacetDefinition::TYPE_STOCK => $this->buildStockView($facet, $criteria, $query),
                FacetDefinition::TYPE_OPTION => $this->buildOptionView($block, $facet, $criteria, $query),
                FacetDefinition::TYPE_ATTRIBUTE => $this->buildAttributeView($block, $facet, $criteria, $query, $localeCode),
                default => null,
            };

            if (null !== $view) {
                $views[] = ['type' => $block->getType(), 'index' => $index] + $view;
            }
        }

        return $views;
    }

    /** @return array<int, TaxonInterface> */
    private function getNavigableTaxons(TaxonInterface $scope, string $mode): array
    {
        $children = $scope->getEnabledChildren()->toArray();
        $parent = $scope->getParent();
        $siblings = null !== $parent && !$parent->isRoot() ? [$parent, ...$parent->getEnabledChildren()->toArray()] : [];

        return match ($mode) {
            FacetBlockInterface::MODE_CHILDREN => $children,
            FacetBlockInterface::MODE_PARENT => $siblings,
            default => [] !== $children ? $children : $siblings,
        };
    }

    /**
     * @param array<string, mixed> $facet
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>|null
     */
    private function buildTaxonView(FacetBlockInterface $block, array $facet, SearchCriteria $criteria, array $query, ?TaxonInterface $scope): ?array
    {
        /** @var array<string, int> $counts */
        $counts = $facet['values'] ?? [];
        if ([] === $counts) {
            return null;
        }

        $taxons = [];
        foreach ($this->taxonRepository->findBy(['code' => array_map('strval', array_keys($counts))]) as $taxon) {
            $taxons[(string) $taxon->getCode()] = $taxon;
        }

        $values = [];
        if (null !== $scope) {
            // A category page: the values are pages, in the order of the tree. Moving to another taxon drops the other choices.
            $navigation = array_intersect_key($query, array_flip(['sort', 'limit']));
            foreach ($this->getNavigableTaxons($scope, $block->getMode()) as $taxon) {
                $code = (string) $taxon->getCode();
                if (!isset($counts[$code]) || $code === $scope->getCode()) {
                    continue;
                }
                $values[] = [
                    'label' => (string) $taxon->getName(),
                    'count' => $counts[$code],
                    'selected' => false,
                    'slug' => $taxon->getSlug(),
                    'query' => $navigation,
                    'parent' => $taxon->getCode() === $scope->getParent()?->getCode(),
                ];
            }
        } else {
            foreach ($counts as $code => $count) {
                if (!isset($taxons[(string) $code])) {
                    continue;
                }
                $selected = in_array((string) $code, $criteria->taxons, true);
                $values[] = [
                    'label' => (string) $taxons[(string) $code]->getName(),
                    'count' => $count,
                    'selected' => $selected,
                    'query' => $this->toggle($query, 'taxon', null, (string) $code, $selected),
                ];
            }
            usort($values, static fn (array $a, array $b): int => [$b['count'], $a['label']] <=> [$a['count'], $b['label']]);
            $values = array_slice($values, 0, $block->getLimit());
        }

        return [] === $values ? null : [
            'title' => $this->getTitle($block, 'akawaka_sylius_open_search.ui.categories'),
            'values' => $values,
        ];
    }

    /**
     * @param array<string, mixed> $facet
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>|null
     */
    private function buildPriceView(array $facet, SearchCriteria $criteria, array $query): ?array
    {
        $min = $facet['min'] ?? null;
        $max = $facet['max'] ?? null;
        if (!is_int($min) || !is_int($max)) {
            return null;
        }

        return [
            'title' => $this->getTitle(null, 'akawaka_sylius_open_search.ui.price'),
            'min' => $min / 100,
            'max' => $max / 100,
            'selected_min' => is_scalar($query['price_min'] ?? null) ? (string) $query['price_min'] : '',
            'selected_max' => is_scalar($query['price_max'] ?? null) ? (string) $query['price_max'] : '',
            'hidden' => $this->flatten(array_diff_key($query, ['price_min' => 1, 'price_max' => 1, 'page' => 1])),
        ];
    }

    /**
     * @param array<string, mixed> $facet
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>|null
     */
    private function buildStockView(array $facet, SearchCriteria $criteria, array $query): ?array
    {
        if (0 === $facet['count'] && !$criteria->inStockOnly) {
            return null;
        }

        return [
            'title' => $this->getTitle(null, 'akawaka_sylius_open_search.ui.availability'),
            'values' => [[
                'label' => $this->translator->trans('akawaka_sylius_open_search.ui.in_stock_only', [], 'akawaka_sylius_open_search'),
                'count' => $facet['count'],
                'selected' => $criteria->inStockOnly,
                'query' => $this->toggle($query, 'in_stock', null, '1', $criteria->inStockOnly, false),
            ]],
        ];
    }

    /**
     * @param array<string, mixed> $facet
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>|null
     */
    private function buildOptionView(FacetBlockInterface $block, array $facet, SearchCriteria $criteria, array $query): ?array
    {
        $code = (string) $block->getOptionCode();
        /** @var array<int, array{value: string, label: string, count: int}> $facetValues */
        $facetValues = $facet['values'] ?? [];
        $values = [];
        foreach ($facetValues as $value) {
            $selected = in_array($value['value'], $criteria->options[$code] ?? [], true);
            $values[] = [
                'label' => $value['label'],
                'count' => $value['count'],
                'selected' => $selected,
                'query' => $this->toggle($query, 'option', $code, $value['value'], $selected),
            ];
        }

        if ([] === $values) {
            return null;
        }

        $option = $this->optionRepository->findOneBy(['code' => $code]);

        return [
            'title' => $block->getTitle() ?? (string) $option?->getName() ?: $code,
            'values' => $this->sortValues($values),
        ];
    }

    /**
     * @param array<string, mixed> $facet
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>|null
     */
    private function buildAttributeView(FacetBlockInterface $block, array $facet, SearchCriteria $criteria, array $query, string $localeCode): ?array
    {
        $code = (string) $block->getAttributeCode();
        $attribute = $this->attributeRepository->findOneBy(['code' => $code]);
        $choices = null !== $attribute && 'select' === $attribute->getType() ? ($attribute->getConfiguration()['choices'] ?? []) : [];

        /** @var array<int, array{value: string, label: string, count: int}> $facetValues */
        $facetValues = $facet['values'] ?? [];
        $values = [];
        foreach ($facetValues as $value) {
            $selected = in_array($value['value'], $criteria->attributes[$code] ?? [], true);
            $values[] = [
                'label' => $this->getAttributeLabel($value['value'], $choices, $localeCode, $attribute?->getType()),
                'count' => $value['count'],
                'selected' => $selected,
                'query' => $this->toggle($query, 'attribute', $code, $value['value'], $selected),
            ];
        }

        if ([] === $values) {
            return null;
        }

        return [
            'title' => $block->getTitle() ?? (string) $attribute?->getName() ?: $code,
            'values' => $this->sortValues($values),
        ];
    }

    /** @param array<string, array<string, string>>|mixed $choices */
    private function getAttributeLabel(string $value, mixed $choices, string $localeCode, ?string $type): string
    {
        if ('checkbox' === $type) {
            return $this->translator->trans('true' === $value ? 'sylius.ui.yes_label' : 'sylius.ui.no_label', [], 'messages');
        }

        $translations = is_array($choices) && is_array($choices[$value] ?? null) ? $choices[$value] : [];
        $label = $translations[$localeCode] ?? $translations[substr($localeCode, 0, 2)] ?? ([] !== $translations ? reset($translations) : null);

        return is_string($label) && '' !== $label ? $label : $value;
    }

    /**
     * @param array<int, array<string, mixed>> $values
     *
     * @return array<int, array<string, mixed>>
     */
    private function sortValues(array $values): array
    {
        usort($values, static fn (array $a, array $b): int => [$b['count'], $a['label']] <=> [$a['count'], $b['label']]);

        return $values;
    }

    private function getTitle(?FacetBlockInterface $block, string $translationKey): string
    {
        return $block?->getTitle() ?? $this->translator->trans($translationKey, [], 'akawaka_sylius_open_search');
    }

    /**
     * The query string obtained by (un)selecting a value: the page is reset, the other choices stay.
     *
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>
     */
    private function toggle(array $query, string $parameter, ?string $code, string $value, bool $selected, bool $multiple = true): array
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

    /**
     * The query string as a list of form fields, to keep it when a small form is submitted.
     *
     * @param array<int|string, mixed> $query
     *
     * @return array<int, array{name: string, value: string}>
     */
    private function flatten(array $query, string $prefix = ''): array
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
}
