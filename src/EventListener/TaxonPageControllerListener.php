<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\EventListener;

use AKAWAKA\SyliusOpenSearchPlugin\Controller\Shop\TaxonController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;

/**
 * Serves the taxon pages of Sylius with OpenSearch, without depending on how the application imports its routes.
 * The native controller is kept as a fallback for when OpenSearch is not available.
 */
final class TaxonPageControllerListener
{
    public const ROUTE = 'sylius_shop_product_index';

    public function __construct(private readonly TaxonController $taxonController)
    {
    }

    public function __invoke(ControllerEvent $event): void
    {
        if (!$event->isMainRequest() || self::ROUTE !== $event->getRequest()->attributes->get('_route')) {
            return;
        }

        $native = $event->getController();
        $event->setController(function (Request $request) use ($native): Response {
            /** @var callable(Request): Response $fallback */
            $fallback = static fn (Request $request): Response => $native($request);

            return ($this->taxonController)($request, $fallback);
        });
    }
}
