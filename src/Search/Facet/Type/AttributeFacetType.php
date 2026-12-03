<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlockInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Attribute\AsFacetType;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetDefinition;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\QueryStringHelper;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use Sylius\Component\Product\Model\ProductAttributeInterface;
use Sylius\Component\Taxonomy\Model\TaxonInterface;
use Sylius\Resource\Doctrine\Persistence\RepositoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsFacetType(type: FacetDefinition::TYPE_ATTRIBUTE, label: 'akawaka_sylius_open_search.facet.type.attribute', priority: 60)]
final class AttributeFacetType extends AbstractNestedFacetType
{
    /** @param RepositoryInterface<ProductAttributeInterface> $attributeRepository */
    public function __construct(
        TranslatorInterface $translator,
        QueryStringHelper $queryString,
        private readonly RepositoryInterface $attributeRepository,
    ) {
        parent::__construct($translator, $queryString);
    }

    protected function getPath(): string
    {
        return 'attributes';
    }

    public function buildFilters(SearchCriteria $criteria): array
    {
        return $this->buildNestedFilters(FacetDefinition::TYPE_ATTRIBUTE, $criteria->attributes);
    }

    public function createDefinition(string $key, FacetBlockInterface $block, ?TaxonInterface $scope): FacetDefinition
    {
        return new FacetDefinition($key, FacetDefinition::TYPE_ATTRIBUTE, $block->getAttributeCode(), $block->getLimit());
    }

    public function buildView(FacetViewContext $context): ?array
    {
        $code = (string) $context->block->getAttributeCode();
        $attribute = $this->attributeRepository->findOneBy(['code' => $code]);
        $choices = null !== $attribute && 'select' === $attribute->getType() ? ($attribute->getConfiguration()['choices'] ?? []) : [];

        /** @var array<int, array{value: string, label: string, count: int}> $facetValues */
        $facetValues = $context->facet['values'] ?? [];
        $values = [];
        foreach ($facetValues as $value) {
            $selected = in_array($value['value'], $context->criteria->attributes[$code] ?? [], true);
            $values[] = [
                'label' => $this->getAttributeLabel($value['value'], $choices, $context->localeCode, $attribute?->getType()),
                'count' => $value['count'],
                'selected' => $selected,
                'query' => $this->queryString->toggle($context->query, 'attribute', $code, $value['value'], $selected),
            ];
        }

        if ([] === $values) {
            return null;
        }

        return [
            'title' => $context->block->getTitle() ?? (string) $attribute?->getName() ?: $code,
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
}
