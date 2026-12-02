<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search;

use AKAWAKA\SyliusOpenSearchPlugin\Exception\SearchUnavailableException;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetSidebarBuilder;
use Pagerfanta\Adapter\FixedAdapter;
use Pagerfanta\Pagerfanta;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Taxonomy\Model\TaxonInterface;
use Symfony\Component\HttpFoundation\Request;

/** Runs the search of a request, with the facet blocks configured for the page, and loads the products. */
class ListingProvider
{
    public function __construct(
        private readonly ProductSearcher $searcher,
        private readonly SearchedProductsProvider $productsProvider,
        private readonly SearchCriteriaFactory $criteriaFactory,
        private readonly FacetSidebarBuilder $sidebarBuilder,
    ) {
    }

    /**
     * @param ?TaxonInterface $scope the taxon of a taxon page, null for the search page
     *
     * @throws SearchUnavailableException
     */
    public function provide(Request $request, ChannelInterface $channel, string $localeCode, ?TaxonInterface $scope = null): Listing
    {
        $blocks = $this->sidebarBuilder->getBlocks($scope);
        $criteria = $this->criteriaFactory->create(
            $request,
            (string) $channel->getCode(),
            $localeCode,
            $this->sidebarBuilder->getDefinitions($blocks, $scope),
            $scope?->getCode(),
        );

        $result = $this->searcher->search($criteria);
        $products = $this->productsProvider->getProducts($result->productIds, $channel);

        $paginator = new Pagerfanta(new FixedAdapter($result->total, $products));
        $paginator->setMaxPerPage($criteria->perPage);
        $paginator->setCurrentPage(min($criteria->page, $result->getPageCount()));

        return new Listing(
            $criteria,
            $result,
            $products,
            $paginator,
            $this->sidebarBuilder->buildViews($blocks, $result, $criteria, $request->query->all(), $scope, $localeCode),
            $this->criteriaFactory->getLimits(),
        );
    }
}
