<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlockInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Attribute\AsFacetType;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetDefinition;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\QueryStringHelper;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use Sylius\Component\Taxonomy\Model\TaxonInterface;
use Sylius\Resource\Doctrine\Persistence\RepositoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsFacetType(type: FacetDefinition::TYPE_TAXON, label: 'akawaka_sylius_open_search.facet.type.taxon', priority: 100)]
final class TaxonFacetType extends AbstractFacetType
{
    /** @param RepositoryInterface<TaxonInterface> $taxonRepository */
    public function __construct(
        TranslatorInterface $translator,
        QueryStringHelper $queryString,
        private readonly RepositoryInterface $taxonRepository,
    ) {
        parent::__construct($translator, $queryString);
    }

    public function buildFilters(SearchCriteria $criteria): array
    {
        return [] === $criteria->taxons ? [] : [FacetDefinition::TYPE_TAXON => ['terms' => ['taxons' => $criteria->taxons]]];
    }

    public function createDefinition(string $key, FacetBlockInterface $block, ?TaxonInterface $scope): FacetDefinition
    {
        return new FacetDefinition(
            $key,
            FacetDefinition::TYPE_TAXON,
            null,
            $block->getLimit(),
            null !== $scope ? array_map(
                static fn (TaxonInterface $taxon): string => (string) $taxon->getCode(),
                $this->getNavigableTaxons($scope, $block->getMode()),
            ) : [],
        );
    }

    public function buildAggregation(FacetDefinition $facet): array
    {
        return ['values' => ['terms' => array_filter([
            'field' => 'taxons',
            'size' => [] === $facet->include ? $facet->limit : count($facet->include),
            'include' => [] === $facet->include ? null : $facet->include,
        ])]];
    }

    public function parse(array $aggregation): array
    {
        return ['values' => Aggregation::getCounts(Aggregation::get($aggregation, 'values'))];
    }

    public function buildView(FacetViewContext $context): ?array
    {
        $block = $context->block;
        $scope = $context->scope;
        /** @var array<string, int> $counts */
        $counts = $context->facet['values'] ?? [];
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
            $navigation = array_intersect_key($context->query, array_flip(['sort', 'limit']));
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
                $selected = in_array((string) $code, $context->criteria->taxons, true);
                $values[] = [
                    'label' => (string) $taxons[(string) $code]->getName(),
                    'count' => $count,
                    'selected' => $selected,
                    'query' => $this->queryString->toggle($context->query, 'taxon', null, (string) $code, $selected),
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
}
