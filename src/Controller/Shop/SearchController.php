<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Controller\Shop;

use AKAWAKA\SyliusOpenSearchPlugin\Exception\SearchUnavailableException;
use AKAWAKA\SyliusOpenSearchPlugin\Search\ListingProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\SortRegistry;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Locale\Context\LocaleContextInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

final class SearchController
{
    public function __construct(
        private readonly ListingProvider $listingProvider,
        private readonly ChannelContextInterface $channelContext,
        private readonly LocaleContextInterface $localeContext,
        private readonly Environment $twig,
        private readonly SortRegistry $sorts,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        /** @var ChannelInterface $channel */
        $channel = $this->channelContext->getChannel();

        try {
            $listing = $this->listingProvider->provide($request, $channel, $this->localeContext->getLocaleCode());
        } catch (SearchUnavailableException) {
            return new Response($this->twig->render('@AKAWAKASyliusOpenSearchPlugin/shop/search/index.html.twig', [
                'unavailable' => true,
                'listing' => null,
                'query_string' => (string) $request->query->get('q', ''),
            ]), Response::HTTP_SERVICE_UNAVAILABLE);
        }

        if ($listing->isOutOfRange()) {
            $query = $request->query->all();
            $query['page'] = $listing->result->getPageCount();

            return new RedirectResponse($request->getBaseUrl() . $request->getPathInfo() . '?' . http_build_query($query));
        }

        return new Response($this->twig->render('@AKAWAKASyliusOpenSearchPlugin/shop/search/index.html.twig', [
            'unavailable' => false,
            'listing' => $listing,
            'criteria' => $listing->criteria,
            'sorts' => $this->sorts->getMenu(null),
            'query_string' => $listing->criteria->query,
        ]));
    }
}
