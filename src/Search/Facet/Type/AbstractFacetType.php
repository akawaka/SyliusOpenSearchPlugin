<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlockInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Attribute\AsFacetType;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetDefinition;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\QueryStringHelper;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use Sylius\Component\Taxonomy\Model\TaxonInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Defaults for the facet types that need no selection of their own. */
abstract class AbstractFacetType implements FacetTypeInterface
{
    public function __construct(
        protected readonly TranslatorInterface $translator,
        protected readonly QueryStringHelper $queryString,
    ) {
    }

    public function readSelection(Request $request): mixed
    {
        return null;
    }

    public function buildFilters(SearchCriteria $criteria): array
    {
        return [];
    }

    public function getFilterKey(FacetDefinition $facet): string
    {
        return $facet->type;
    }

    public function createDefinition(string $key, FacetBlockInterface $block, ?TaxonInterface $scope): FacetDefinition
    {
        return new FacetDefinition($key, AsFacetType::of($this)->type, null, $block->getLimit());
    }

    /** The title set in the administration, else the translation (domain "akawaka_sylius_open_search"). */
    protected function getTitle(?FacetBlockInterface $block, string $translationKey): string
    {
        return $block?->getTitle() ?? $this->translator->trans($translationKey, [], 'akawaka_sylius_open_search');
    }
}
