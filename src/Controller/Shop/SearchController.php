<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Controller\Shop;

use AKAWAKA\SyliusOpenSearchPlugin\Exception\SearchUnavailableException;
use AKAWAKA\SyliusOpenSearchPlugin\Search\ProductSearcher;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchedProductsProvider;
use Pagerfanta\Adapter\FixedAdapter;
use Pagerfanta\Pagerfanta;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Locale\Context\LocaleContextInterface;
use Sylius\Component\Taxonomy\Model\TaxonInterface;
use Sylius\Resource\Doctrine\Persistence\RepositoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

final class SearchController
{
    /** @param RepositoryInterface<TaxonInterface> $taxonRepository */
    public function __construct(
        private readonly ProductSearcher $searcher,
        private readonly SearchedProductsProvider $productsProvider,
        private readonly ChannelContextInterface $channelContext,
        private readonly LocaleContextInterface $localeContext,
        private readonly RepositoryInterface $taxonRepository,
        private readonly Environment $twig,
        private readonly int $perPage,
        /** @var array<int, int> */
        private readonly array $perPageOptions = [],
    ) {
    }

    public function __invoke(Request $request): Response
    {
        /** @var ChannelInterface $channel */
        $channel = $this->channelContext->getChannel();

        $criteria = new SearchCriteria(
            (string) $channel->getCode(),
            $this->localeContext->getLocaleCode(),
            $this->getString($request, 'q'),
            max(1, $request->query->getInt('page', 1)),
            $this->getPerPage($request),
            $this->getString($request, 'sort', SearchCriteria::SORT_RELEVANCE),
            array_values(array_filter($request->query->all('taxon'), 'is_string')),
            $this->toMinorUnits($this->getString($request, 'price_min')),
            $this->toMinorUnits($this->getString($request, 'price_max')),
            $request->query->getBoolean('in_stock'),
        );

        try {
            $result = $this->searcher->search($criteria);
        } catch (SearchUnavailableException) {
            return new Response($this->twig->render('@AKAWAKASyliusOpenSearchPlugin/shop/search/index.html.twig', [
                'criteria' => $criteria,
                'unavailable' => true,
                'products' => [],
                'paginator' => null,
                'facets' => [],
                'total' => 0,
                'limits' => $this->getLimits(),
            ]), Response::HTTP_SERVICE_UNAVAILABLE);
        }

        // Out-of-range page (e.g. a stale link): send the visitor to the last page.
        if ($result->total > 0 && $criteria->page > $result->getPageCount()) {
            $query = $request->query->all();
            $query['page'] = $result->getPageCount();

            return new RedirectResponse($request->getBaseUrl() . $request->getPathInfo() . '?' . http_build_query($query));
        }

        $products = $this->productsProvider->getProducts($result->productIds, $channel);

        $paginator = new Pagerfanta(new FixedAdapter($result->total, $products));
        $paginator->setMaxPerPage($criteria->perPage);
        $paginator->setCurrentPage($criteria->page);

        return new Response($this->twig->render('@AKAWAKASyliusOpenSearchPlugin/shop/search/index.html.twig', [
            'criteria' => $criteria,
            'unavailable' => false,
            'products' => $products,
            'paginator' => $paginator,
            'facets' => $this->buildTaxonFacets($result->taxonFacets, $criteria->taxons),
            'total' => $result->total,
            'limits' => $this->getLimits(),
            'sorts' => SearchCriteria::SORTS,
            'price_min' => $this->getString($request, 'price_min'),
            'price_max' => $this->getString($request, 'price_max'),
        ]));
    }

    /**
     * @param array<string, int> $counts
     * @param array<int, string> $selected
     *
     * @return array<int, array{code: string, name: string, count: int, selected: bool}>
     */
    private function buildTaxonFacets(array $counts, array $selected): array
    {
        if ([] === $counts) {
            return [];
        }

        $facets = [];
        foreach ($this->taxonRepository->findBy(['code' => array_map('strval', array_keys($counts))]) as $taxon) {
            $code = (string) $taxon->getCode();
            $facets[] = [
                'code' => $code,
                'name' => (string) $taxon->getName(),
                'count' => $counts[$code] ?? 0,
                'selected' => in_array($code, $selected, true),
            ];
        }

        usort($facets, static fn (array $a, array $b): int => [$b['count'], $a['name']] <=> [$a['count'], $b['name']]);

        return $facets;
    }

    /** @return array<int, int> */
    private function getLimits(): array
    {
        $limits = array_values(array_unique([$this->perPage, ...$this->perPageOptions]));
        sort($limits);

        return $limits;
    }

    private function getPerPage(Request $request): int
    {
        $limit = $request->query->getInt('limit');

        return in_array($limit, $this->getLimits(), true) ? $limit : $this->perPage;
    }

    private function getString(Request $request, string $key, string $default = ''): string
    {
        // A non-scalar value (?q[]=x) makes Symfony answer with a 400 Bad Request.
        return (string) $request->query->get($key, $default);
    }

    private function toMinorUnits(string $amount): ?int
    {
        $amount = str_replace(',', '.', trim($amount));

        return is_numeric($amount) && (float) $amount >= 0 ? (int) round((float) $amount * 100) : null;
    }
}
