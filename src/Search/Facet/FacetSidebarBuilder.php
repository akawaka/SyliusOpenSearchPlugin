<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Facet;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlock;
use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlockInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Repository\FacetBlockRepositoryInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type\FacetViewContext;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchResult;
use Sylius\Component\Taxonomy\Model\TaxonInterface;

/**
 * Chooses the facet blocks of a page, tells OpenSearch what to count and, once the answer is known,
 * prepares what the templates display: titles, values, counts and the query string each link leads to.
 * What is specific to a type of block is left to its FacetTypeInterface.
 */
final class FacetSidebarBuilder
{
    private const DEFAULT_TEMPLATE = '@AKAWAKASyliusOpenSearchPlugin/shop/shared/facets/values.html.twig';

    public function __construct(
        private readonly FacetBlockRepositoryInterface $blockRepository,
        private readonly FacetTypeRegistry $facetTypes,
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
     * Blocks of a type that no longer exists (a class removed) are ignored.
     *
     * @param array<int, FacetBlockInterface> $blocks
     *
     * @return array<int, FacetDefinition> indexed like the blocks
     */
    public function getDefinitions(array $blocks, ?TaxonInterface $scope): array
    {
        $definitions = [];
        foreach (array_values($blocks) as $index => $block) {
            $type = (string) $block->getType();
            if ($this->facetTypes->has($type)) {
                $definitions[$index] = $this->facetTypes->get($type)->createDefinition((string) $index, $block, $scope);
            }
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
            $type = (string) $block->getType();
            if (null === $facet || !$this->facetTypes->has($type)) {
                continue;
            }

            $view = $this->facetTypes->get($type)->buildView(new FacetViewContext($block, $facet, $criteria, $query, $scope, $localeCode));
            if (null !== $view) {
                // The template of the type wins over the default one.
                $views[] = ['type' => $type, 'index' => $index] + $view + ['template' => self::DEFAULT_TEMPLATE];
            }
        }

        return $views;
    }
}
