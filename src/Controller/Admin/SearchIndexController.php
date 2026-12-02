<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Controller\Admin;

use AKAWAKA\SyliusOpenSearchPlugin\Message\ReindexProducts;
use AKAWAKA\SyliusOpenSearchPlugin\Status\IndexStatusProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Synonym\SynonymSynchronizer;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/** Shows the state of the indices and lets an administrator rebuild them or apply the synonyms. */
final class SearchIndexController
{
    public const CSRF_TOKEN_ID = 'akawaka_sylius_open_search_index';

    public function __construct(
        private readonly IndexStatusProvider $statusProvider,
        private readonly SynonymSynchronizer $synonymSynchronizer,
        private readonly MessageBusInterface $bus,
        private readonly Environment $twig,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        private readonly TranslatorInterface $translator,
        private readonly ?string $transport,
    ) {
    }

    public function index(): Response
    {
        $reachable = $this->statusProvider->isReachable();

        return new Response($this->twig->render('@AKAWAKASyliusOpenSearchPlugin/admin/search_index/index.html.twig', [
            'reachable' => $reachable,
            'statuses' => $reachable ? $this->statusProvider->getStatuses() : [],
            'csrf_token_id' => self::CSRF_TOKEN_ID,
            'asynchronous' => null !== $this->transport,
        ]));
    }

    public function reindex(Request $request): RedirectResponse
    {
        if (!$this->isValid($request)) {
            return $this->redirect($request, 'error', 'akawaka_sylius_open_search.admin.index.invalid_token');
        }

        $channel = $this->nullable($request, 'channel');
        $locale = $this->nullable($request, 'locale');

        try {
            $this->bus->dispatch(new ReindexProducts($channel, $locale));
        } catch (\Throwable $exception) {
            return $this->redirect($request, 'error', 'akawaka_sylius_open_search.admin.index.reindex_failed', ['%error%' => $this->shorten($exception)]);
        }

        return $this->redirect($request, 'success', null === $this->transport
            ? 'akawaka_sylius_open_search.admin.index.reindexed'
            : 'akawaka_sylius_open_search.admin.index.reindex_scheduled');
    }

    public function syncSynonyms(Request $request): RedirectResponse
    {
        if (!$this->isValid($request)) {
            return $this->redirect($request, 'error', 'akawaka_sylius_open_search.admin.index.invalid_token');
        }

        try {
            $this->synonymSynchronizer->sync(null, null, true);
        } catch (\Throwable $exception) {
            return $this->redirect($request, 'error', 'akawaka_sylius_open_search.admin.index.synonyms_failed', ['%error%' => $this->shorten($exception)]);
        }

        return $this->redirect($request, 'success', 'akawaka_sylius_open_search.admin.index.synonyms_synced');
    }

    private function isValid(Request $request): bool
    {
        return $this->csrfTokenManager->isTokenValid(new CsrfToken(self::CSRF_TOKEN_ID, (string) $request->request->get('_csrf_token')));
    }

    private function nullable(Request $request, string $key): ?string
    {
        $value = (string) $request->request->get($key, '');

        return '' === $value ? null : $value;
    }

    private function shorten(\Throwable $exception): string
    {
        $previous = $exception->getPrevious() ?? $exception;

        return mb_substr($previous->getMessage(), 0, 200);
    }

    /** @param array<string, string> $parameters */
    private function redirect(Request $request, string $type, string $message, array $parameters = []): RedirectResponse
    {
        $session = $request->hasSession() ? $request->getSession() : null;
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($type, $this->translator->trans($message, $parameters, 'messages'));
        }

        return new RedirectResponse($this->urlGenerator->generate('akawaka_sylius_open_search_admin_search_index'));
    }
}
