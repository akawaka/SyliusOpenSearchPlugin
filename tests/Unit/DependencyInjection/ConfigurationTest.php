<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\DependencyInjection;

use AKAWAKA\SyliusOpenSearchPlugin\DependencyInjection\AKAWAKASyliusOpenSearchExtension;
use AKAWAKA\SyliusOpenSearchPlugin\DependencyInjection\Configuration;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class ConfigurationTest extends TestCase
{
    public function test_listeners_are_enabled_by_default(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), []);

        self::assertTrue($config['indexing']['incremental']['enabled']);
        self::assertNull($config['indexing']['incremental']['transport']);
        self::assertTrue($config['synonyms']['sync_on_change']);
        self::assertSame([12, 24, 48], $config['search']['per_page_options']);
        self::assertTrue($config['facets']['taxon_page']);
    }

    public function test_listeners_are_registered_by_default(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->hasDefinition('akawaka_sylius_open_search.listener.product_change'));
        self::assertTrue($container->hasDefinition('akawaka_sylius_open_search.listener.synonym_change'));
    }

    public function test_incremental_indexing_can_be_disabled(): void
    {
        $container = $this->load(['indexing' => ['incremental' => ['enabled' => false]]]);

        self::assertFalse($container->hasDefinition('akawaka_sylius_open_search.listener.product_change'));
        self::assertTrue($container->hasDefinition('akawaka_sylius_open_search.listener.synonym_change'));
        // Messages already queued are still handled.
        self::assertTrue($container->hasDefinition('akawaka_sylius_open_search.message_handler.sync_products'));
    }

    public function test_the_synonym_listener_can_be_disabled(): void
    {
        $container = $this->load(['synonyms' => ['sync_on_change' => false]]);

        self::assertFalse($container->hasDefinition('akawaka_sylius_open_search.listener.synonym_change'));
        self::assertTrue($container->hasDefinition('akawaka_sylius_open_search.listener.product_change'));
    }

    public function test_updates_are_routed_to_the_configured_transport(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension($extension = new AKAWAKASyliusOpenSearchExtension());
        $container->loadFromExtension($extension->getAlias(), ['indexing' => ['incremental' => ['transport' => 'main']]]);

        $extension->prepend($container);

        /** @var array<int, array{messenger: array{routing?: array<string, array{senders: array<int, string>}>, buses: array<string, mixed>}}> $framework */
        $framework = $container->getExtensionConfig('framework');
        $messenger = $framework[0]['messenger'];

        self::assertSame(['main'], $messenger['routing']['AKAWAKA\SyliusOpenSearchPlugin\Message\SyncProducts']['senders']);
        self::assertSame(['main'], $messenger['routing']['AKAWAKA\SyliusOpenSearchPlugin\Message\SyncTaxonProducts']['senders']);
        self::assertArrayHasKey('akawaka_sylius_open_search.bus', $messenger['buses']);
    }

    public function test_without_transport_the_updates_are_handled_immediately(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension($extension = new AKAWAKASyliusOpenSearchExtension());
        $container->loadFromExtension($extension->getAlias(), []);

        $extension->prepend($container);

        /** @var array<int, array{messenger: array<string, mixed>}> $framework */
        $framework = $container->getExtensionConfig('framework');

        self::assertArrayNotHasKey('routing', $framework[0]['messenger']);
    }

    public function test_inline_completion_is_enabled_by_default(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), []);

        self::assertTrue($config['autocomplete']['inline_completion']);
        self::assertSame(2, $config['autocomplete']['min_length']);
    }

    public function test_the_search_box_receives_the_autocomplete_settings(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension($extension = new AKAWAKASyliusOpenSearchExtension());
        $container->loadFromExtension($extension->getAlias(), ['autocomplete' => ['min_length' => 4, 'inline_completion' => false]]);

        $extension->prepend($container);

        /** @var array<int, array{globals: array<string, mixed>}> $twig */
        $twig = $container->getExtensionConfig('twig');

        self::assertSame(4, $twig[0]['globals']['akawaka_search_min_length']);
        self::assertFalse($twig[0]['globals']['akawaka_search_inline_completion']);
    }

    /** @param array<string, mixed> $config */
    private function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.project_dir', __DIR__);
        (new AKAWAKASyliusOpenSearchExtension())->load([$config], $container);

        return $container;
    }
}
