<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlockInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Attribute\AsFacetType;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetDefinition;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\QueryStringHelper;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use Sylius\Component\Product\Model\ProductOptionInterface;
use Sylius\Component\Taxonomy\Model\TaxonInterface;
use Sylius\Resource\Doctrine\Persistence\RepositoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsFacetType(type: FacetDefinition::TYPE_OPTION, label: 'akawaka_sylius_open_search.facet.type.option', priority: 70)]
final class OptionFacetType extends AbstractNestedFacetType
{
    /** @param RepositoryInterface<ProductOptionInterface> $optionRepository */
    public function __construct(
        TranslatorInterface $translator,
        QueryStringHelper $queryString,
        private readonly RepositoryInterface $optionRepository,
    ) {
        parent::__construct($translator, $queryString);
    }

    protected function getPath(): string
    {
        return 'options';
    }

    public function buildFilters(SearchCriteria $criteria): array
    {
        return $this->buildNestedFilters(FacetDefinition::TYPE_OPTION, $criteria->options);
    }

    public function createDefinition(string $key, FacetBlockInterface $block, ?TaxonInterface $scope): FacetDefinition
    {
        return new FacetDefinition($key, FacetDefinition::TYPE_OPTION, $block->getOptionCode(), $block->getLimit());
    }

    public function buildView(FacetViewContext $context): ?array
    {
        $code = (string) $context->block->getOptionCode();
        /** @var array<int, array{value: string, label: string, count: int}> $facetValues */
        $facetValues = $context->facet['values'] ?? [];
        $values = [];
        foreach ($facetValues as $value) {
            $selected = in_array($value['value'], $context->criteria->options[$code] ?? [], true);
            $values[] = [
                'label' => $value['label'],
                'count' => $value['count'],
                'selected' => $selected,
                'query' => $this->queryString->toggle($context->query, 'option', $code, $value['value'], $selected),
            ];
        }

        if ([] === $values) {
            return null;
        }

        $option = $this->optionRepository->findOneBy(['code' => $code]);

        return [
            'title' => $context->block->getTitle() ?? (string) $option?->getName() ?: $code,
            'values' => $this->sortValues($values),
        ];
    }
}
