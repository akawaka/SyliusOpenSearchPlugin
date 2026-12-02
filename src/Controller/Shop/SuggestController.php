<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Controller\Shop;

use AKAWAKA\SyliusOpenSearchPlugin\Exception\SearchUnavailableException;
use AKAWAKA\SyliusOpenSearchPlugin\Search\ProductSuggester;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchedProductsProvider;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Locale\Context\LocaleContextInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * Answers the autocomplete with an HTML fragment (list items) rendered by Twig, so the
 * images and prices are those of the storefront and the markup can be overridden.
 */
final class SuggestController
{
    public function __construct(
        private readonly ProductSuggester $suggester,
        private readonly SearchedProductsProvider $productsProvider,
        private readonly ChannelContextInterface $channelContext,
        private readonly LocaleContextInterface $localeContext,
        private readonly Environment $twig,
        private readonly int $minLength,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $query = trim((string) $request->query->get('q', ''));

        if (mb_strlen($query) < $this->minLength) {
            return new Response('', Response::HTTP_NO_CONTENT);
        }

        /** @var ChannelInterface $channel */
        $channel = $this->channelContext->getChannel();

        try {
            $result = $this->suggester->suggest((string) $channel->getCode(), $this->localeContext->getLocaleCode(), $query);
        } catch (SearchUnavailableException) {
            return new Response('', Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $products = $this->productsProvider->getProducts($result->productIds, $channel);

        if ([] === $products && [] === $result->terms) {
            return new Response('', Response::HTTP_NO_CONTENT);
        }

        $response = new Response($this->twig->render('@AKAWAKASyliusOpenSearchPlugin/shop/search/suggest.html.twig', [
            'query' => $query,
            'products' => $products,
            'terms' => $result->terms,
        ]));
        $response->setPrivate();
        $response->setMaxAge(30);

        return $response;
    }
}
