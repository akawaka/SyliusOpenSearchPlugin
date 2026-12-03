<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Controller\Shop;

use AKAWAKA\SyliusOpenSearchPlugin\Exception\SearchUnavailableException;
use AKAWAKA\SyliusOpenSearchPlugin\Search\ListingProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\SortRegistry;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Locale\Context\LocaleContextInterface;
use Sylius\Component\Taxonomy\Model\TaxonInterface;
use Sylius\Component\Taxonomy\Repository\TaxonRepositoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;

/** The product listing of a taxon (route `sylius_shop_product_index`), served by OpenSearch. */
final class TaxonController
{
    /** @param TaxonRepositoryInterface<TaxonInterface> $taxonRepository */
    public function __construct(
        private readonly ListingProvider $listingProvider,
        private readonly TaxonRepositoryInterface $taxonRepository,
        private readonly ChannelContextInterface $channelContext,
        private readonly LocaleContextInterface $localeContext,
        private readonly Environment $twig,
        private readonly SortRegistry $sorts,
    ) {
    }

    /**
     * @param callable(Request): Response $fallback the native Sylius listing, used when OpenSearch cannot answer
     */
    public function __invoke(Request $request, callable $fallback): Response
    {
        /** @var ChannelInterface $channel */
        $channel = $this->channelContext->getChannel();
        $localeCode = $this->localeContext->getLocaleCode();

        $taxon = $this->taxonRepository->findOneBySlug($request->attributes->getString('slug'), $localeCode);
        if (null === $taxon || !$taxon->isEnabled()) {
            throw new NotFoundHttpException();
        }

        try {
            $listing = $this->listingProvider->provide($request, $channel, $localeCode, $taxon);
        } catch (SearchUnavailableException) {
            return $fallback($request);
        }

        if ($listing->isOutOfRange()) {
            $query = $request->query->all();
            $query['page'] = $listing->result->getPageCount();

            return new RedirectResponse($request->getBaseUrl() . $request->getPathInfo() . '?' . http_build_query($query));
        }

        return new Response($this->twig->render('@AKAWAKASyliusOpenSearchPlugin/shop/taxon/index.html.twig', [
            'taxon' => $taxon,
            'listing' => $listing,
            'sorts' => $this->sorts->getMenu($taxon->getCode()),
        ]));
    }
}
