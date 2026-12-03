<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\DependencyInjection;

use AKAWAKA\SyliusOpenSearchPlugin\Document\Attribute\AsDocumentFieldContributor;
use AKAWAKA\SyliusOpenSearchPlugin\Message\ReindexProducts;
use AKAWAKA\SyliusOpenSearchPlugin\Message\SyncProducts;
use AKAWAKA\SyliusOpenSearchPlugin\Message\SyncTaxonProducts;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Attribute\AsFacetType;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Attribute\AsSort;
use Sylius\Bundle\CoreBundle\DependencyInjection\PrependDoctrineMigrationsTrait;
use Sylius\Bundle\ResourceBundle\DependencyInjection\Extension\AbstractResourceExtension;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\XmlFileLoader;

final class AKAWAKASyliusOpenSearchExtension extends AbstractResourceExtension implements PrependExtensionInterface
{
    use PrependDoctrineMigrationsTrait;

    public const BUS = 'akawaka_sylius_open_search.bus';

    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfiguration(new Configuration(), $configs);

        $container->setParameter('akawaka_sylius_open_search.index_prefix', $config['index_prefix']);
        foreach (['connection', 'indexing', 'synonyms', 'search', 'facets', 'autocomplete'] as $section) {
            $container->setParameter('akawaka_sylius_open_search.' . $section, $config[$section]);
            foreach ($config[$section] as $key => $value) {
                $container->setParameter(sprintf('akawaka_sylius_open_search.%s.%s', $section, $key), $value);
            }
        }

        $container->setParameter('akawaka_sylius_open_search.indexing.incremental.enabled', $config['indexing']['incremental']['enabled']);
        $container->setParameter('akawaka_sylius_open_search.indexing.incremental.transport', $config['indexing']['incremental']['transport']);

        $loader = new XmlFileLoader($container, new FileLocator(__DIR__ . '/../../config'));

        $loader->load('services.xml');

        $container->registerAttributeForAutoconfiguration(
            AsDocumentFieldContributor::class,
            static function (ChildDefinition $definition, AsDocumentFieldContributor $attribute): void {
                $definition->addTag(AsDocumentFieldContributor::TAG, ['priority' => $attribute->priority]);
            },
        );

        $container->registerAttributeForAutoconfiguration(
            AsFacetType::class,
            static function (ChildDefinition $definition): void {
                $definition->addTag(AsFacetType::TAG);
            },
        );

        $container->registerAttributeForAutoconfiguration(
            AsSort::class,
            static function (ChildDefinition $definition): void {
                $definition->addTag(AsSort::TAG);
            },
        );

        if (!$config['indexing']['incremental']['enabled']) {
            $container->removeDefinition('akawaka_sylius_open_search.listener.product_change');
        }

        if (!$config['facets']['taxon_page']) {
            $container->removeDefinition('akawaka_sylius_open_search.listener.taxon_page_controller');
        }

        if (!$config['synonyms']['sync_on_change']) {
            $container->removeDefinition('akawaka_sylius_open_search.listener.synonym_change');
        }
    }

    public function prepend(ContainerBuilder $container): void
    {
        $this->prependDoctrineMigrations($container);

        // A bus of our own: no validation or transaction middleware around the index updates.
        $messenger = ['buses' => [self::BUS => ['default_middleware' => ['enabled' => true, 'allow_no_handlers' => false]]]];

        $transport = $this->getConfiguredTransport($container);
        if (null !== $transport) {
            $messenger['routing'] = [
                SyncProducts::class => ['senders' => [$transport]],
                SyncTaxonProducts::class => ['senders' => [$transport]],
                ReindexProducts::class => ['senders' => [$transport]],
            ];
        }

        $container->prependExtensionConfig('framework', ['messenger' => $messenger]);

        // The search box template needs the autocomplete settings to configure the browser side.
        $autocomplete = $this->getProcessedConfig($container)['autocomplete'];
        $container->prependExtensionConfig('twig', ['globals' => [
            'akawaka_search_min_length' => $autocomplete['min_length'],
            'akawaka_search_inline_completion' => $autocomplete['inline_completion'],
        ]]);
    }

    private function getConfiguredTransport(ContainerBuilder $container): ?string
    {
        return $this->getProcessedConfig($container)['indexing']['incremental']['transport'];
    }

    /**
     * @return array{
     *     indexing: array{incremental: array{transport: string|null}},
     *     autocomplete: array{min_length: int, inline_completion: bool},
     * }
     */
    private function getProcessedConfig(ContainerBuilder $container): array
    {
        /** @var array{indexing: array{incremental: array{transport: string|null}}, autocomplete: array{min_length: int, inline_completion: bool}} $config */
        $config = $this->processConfiguration(new Configuration(), $container->getExtensionConfig('akawaka_sylius_open_search'));

        return $config;
    }

    protected function getMigrationsNamespace(): string
    {
        return 'DoctrineMigrations';
    }

    protected function getMigrationsDirectory(): string
    {
        return '@AKAWAKASyliusOpenSearchPlugin/src/Migrations';
    }

    protected function getNamespacesOfMigrationsExecutedBefore(): array
    {
        return [
            'Sylius\Bundle\CoreBundle\Migrations',
        ];
    }
}
