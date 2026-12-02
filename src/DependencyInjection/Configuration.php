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
                    ->end()
                ->end()
                ->arrayNode('search')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('fields')
                            ->info('Searched fields, with their boost.')
                            ->useAttributeAsKey('name')
                            ->floatPrototype()->end()
                            ->defaultValue([
                                'name' => 5.0,
                                'sku' => 4.0,
                                'short_description' => 2.0,
                                'description' => 1.0,
                            ])
                        ->end()
                        ->scalarNode('fuzziness')
                            ->info('"AUTO", "AUTO:3,6", or an edit distance (0, 1, 2).')
                            ->defaultValue('AUTO')
                        ->end()
                        ->integerNode('fuzzy_prefix_length')->min(0)->defaultValue(1)->end()
                        ->integerNode('fuzzy_max_expansions')->min(1)->defaultValue(50)->end()
                        ->integerNode('per_page')->min(1)->defaultValue(12)->end()
                    ->end()
                ->end()
                ->arrayNode('autocomplete')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('min_length')->min(1)->defaultValue(2)->end()
                        ->integerNode('product_suggestions')->min(0)->defaultValue(5)->end()
                        ->integerNode('term_suggestions')->min(0)->defaultValue(5)->end()
                    ->end()
                ->end()
            ->end()
        ;

        return $treeBuilder;
    }
}
