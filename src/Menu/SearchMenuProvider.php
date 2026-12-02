<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Menu;

use Knp\Menu\ItemInterface;
use Sylius\Bundle\AdminBundle\Menu\Provider\MenuProviderInterface;

final class SearchMenuProvider implements MenuProviderInterface
{
    public function __invoke(ItemInterface $menu): void
    {
        $search = $menu
            ->addChild('akawaka_search')
            ->setLabel('akawaka_sylius_open_search.menu.search')
            ->setLabelAttribute('icon', 'tabler:search')
        ;

        $search
            ->addChild('synonyms', ['route' => 'akawaka_sylius_open_search_admin_search_synonym_index', 'extras' => ['routes' => [
                ['route' => 'akawaka_sylius_open_search_admin_search_synonym_create'],
                ['route' => 'akawaka_sylius_open_search_admin_search_synonym_update'],
            ]]])
            ->setLabel('akawaka_sylius_open_search.menu.synonyms')
            ->setLabelAttribute('icon', 'tabler:arrows-exchange')
        ;

        $search
            ->addChild('facets', ['route' => 'akawaka_sylius_open_search_admin_facets'])
            ->setLabel('akawaka_sylius_open_search.menu.facets')
            ->setLabelAttribute('icon', 'tabler:filter')
        ;

        $search
            ->addChild('index', ['route' => 'akawaka_sylius_open_search_admin_search_index'])
            ->setLabel('akawaka_sylius_open_search.menu.index')
            ->setLabelAttribute('icon', 'tabler:database-search')
        ;
    }
}
