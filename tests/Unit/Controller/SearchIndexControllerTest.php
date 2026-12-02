<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Controller;

use AKAWAKA\SyliusOpenSearchPlugin\Controller\Admin\SearchIndexController;
use AKAWAKA\SyliusOpenSearchPlugin\Message\ReindexProducts;
use AKAWAKA\SyliusOpenSearchPlugin\Status\IndexStatusProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Synonym\SynonymSynchronizer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBag;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

final class SearchIndexControllerTest extends TestCase
{
    private FlashBag $flashes;

    /** @var array<int, object> */
    private array $dispatched = [];

    public function test_it_dispatches_the_reindexation_of_one_index(): void
    {
        $controller = $this->controller(valid: true);

        $response = $controller->reindex($this->request(['channel' => 'WEB', 'locale' => 'fr_FR']));

        self::assertEquals([new ReindexProducts('WEB', 'fr_FR')], $this->dispatched);
        self::assertSame('/admin/search-index', $response->headers->get('Location'));
        self::assertSame(['akawaka_sylius_open_search.admin.index.reindexed'], $this->flashes->get('success'));
    }

    public function test_an_empty_scope_reindexes_everything(): void
    {
        $this->controller(valid: true)->reindex($this->request(['channel' => '', 'locale' => '']));

        self::assertEquals([new ReindexProducts(null, null)], $this->dispatched);
    }

    public function test_with_a_transport_the_reindexation_is_only_scheduled(): void
    {
        $this->controller(valid: true, transport: 'main')->reindex($this->request([]));

        self::assertSame(['akawaka_sylius_open_search.admin.index.reindex_scheduled'], $this->flashes->get('success'));
    }

    public function test_an_invalid_token_does_nothing(): void
    {
        $controller = $this->controller(valid: false);

        $controller->reindex($this->request([]));
        self::assertSame(['akawaka_sylius_open_search.admin.index.invalid_token'], $this->flashes->get('error'));

        $controller->syncSynonyms($this->request([]));
        self::assertSame(['akawaka_sylius_open_search.admin.index.invalid_token'], $this->flashes->get('error'));

        self::assertSame([], $this->dispatched);
    }

    public function test_a_failure_is_reported_to_the_administrator(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->method('dispatch')->willThrowException(new \RuntimeException('OpenSearch is down'));

        $this->controller(valid: true, bus: $bus)->reindex($this->request([]));

        self::assertSame(['akawaka_sylius_open_search.admin.index.reindex_failed'], $this->flashes->get('error'));
    }

    public function test_synonyms_are_applied_to_every_index(): void
    {
        $synchronizer = $this->createMock(SynonymSynchronizer::class);
        $synchronizer->expects(self::once())->method('sync')->with(null, null, true)->willReturn([]);

        $this->controller(valid: true, synchronizer: $synchronizer)->syncSynonyms($this->request([]));

        self::assertSame(['akawaka_sylius_open_search.admin.index.synonyms_synced'], $this->flashes->get('success'));
    }

    /** @param array<string, string> $post */
    private function request(array $post): Request
    {
        $this->flashes = new FlashBag();
        $session = $this->createMock(FlashBagAwareSessionInterface::class);
        $session->method('getFlashBag')->willReturn($this->flashes);

        $request = new Request([], ['_csrf_token' => 'token'] + $post);
        $request->setSession($session);

        return $request;
    }

    private function controller(bool $valid, ?string $transport = null, ?MessageBusInterface $bus = null, ?SynonymSynchronizer $synchronizer = null): SearchIndexController
    {
        $this->dispatched = [];
        if (null === $bus) {
            $bus = $this->createMock(MessageBusInterface::class);
            $bus->method('dispatch')->willReturnCallback(function (object $message): Envelope {
                $this->dispatched[] = $message;

                return new Envelope($message);
            });
        }

        $csrf = $this->createMock(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturn($valid);

        $router = $this->createMock(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn('/admin/search-index');

        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        return new SearchIndexController(
            $this->createMock(IndexStatusProvider::class),
            $synchronizer ?? $this->createMock(SynonymSynchronizer::class),
            $bus,
            $this->createMock(Environment::class),
            $router,
            $csrf,
            $translator,
            $transport,
        );
    }
}
