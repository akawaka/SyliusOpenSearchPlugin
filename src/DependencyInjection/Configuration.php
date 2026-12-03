<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('akawaka_sylius_open_search');
        $rootNode = $treeBuilder->getRootNode();

        $rootNode
            ->children()
                ->arrayNode('connection')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('hosts')
                            ->scalarPrototype()->end()
                            ->defaultValue(['%env(OPENSEARCH_URL)%'])
                        ->end()
                        ->scalarNode('username')->defaultNull()->end()
                        ->scalarNode('password')->defaultNull()->end()
                        ->booleanNode('ssl_verification')->defaultTrue()->end()
                    ->end()
                ->end()
                ->scalarNode('index_prefix')
                    ->cannotBeEmpty()
                    ->defaultValue('sylius_product')
                ->end()
                ->arrayNode('indexing')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('batch_size')->min(1)->defaultValue(500)->end()
                        ->integerNode('number_of_shards')->min(1)->defaultValue(1)->end()
                        ->integerNode('number_of_replicas')->min(0)->defaultValue(0)->end()
                        ->arrayNode('incremental')
                            ->info('Keeps the indices up to date when the catalog changes (products, variants, prices, stock, taxons...).')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->booleanNode('enabled')
                                    ->info('Set to false to disable the Doctrine listener: only akawaka:opensearch:reindex then updates the indices.')
                                    ->defaultTrue()
                                ->end()
                                ->scalarNode('transport')
                                    ->info('Messenger transport that handles the updates, and the reindexation requested from the administration, asynchronously (e.g. "main"). Null: handled during the request.')
                                    ->defaultNull()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('synonyms')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('sync_on_change')
                            ->info('Set to false to disable the listener applying synonyms to the indices when they are saved in the administration: use akawaka:opensearch:synonyms:sync instead.')
                            ->defaultTrue()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('search')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('fields')
                            ->info('Searched fields, with their boost. Added to the boosts declared by the document contributors (#[AsDocumentFieldContributor(searchBoost: ...)]) and overriding them; 0 removes a field. Built-in: name 5, sku 4, short_description 2, description 1.')
                            ->useAttributeAsKey('name')
                            ->floatPrototype()->end()
                            ->defaultValue([])
                        ->end()
                        ->scalarNode('fuzziness')
                            ->info('"AUTO", "AUTO:3,6", or an edit distance (0, 1, 2).')
                            ->defaultValue('AUTO')
                        ->end()
                        ->integerNode('fuzzy_prefix_length')->min(0)->defaultValue(1)->end()
                        ->integerNode('fuzzy_max_expansions')->min(1)->defaultValue(50)->end()
                        ->integerNode('per_page')->min(1)->defaultValue(12)->end()
                        ->arrayNode('per_page_options')
                            ->info('Page sizes offered in the "Show" menu of the search page.')
                            ->integerPrototype()->min(1)->end()
                            ->defaultValue([12, 24, 48])
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('facets')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('taxon_page')
                            ->info('Set to false to keep the native Sylius product listing on the taxon pages (the facets then only apply to the search page).')
                            ->defaultTrue()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('autocomplete')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('min_length')->min(1)->defaultValue(2)->end()
                        ->booleanNode('inline_completion')->defaultTrue()->end()
                        ->integerNode('product_suggestions')->min(0)->defaultValue(5)->end()
                        ->integerNode('term_suggestions')->min(0)->defaultValue(5)->end()
                    ->end()
                ->end()
            ->end()
        ;

        return $treeBuilder;
    }
}
