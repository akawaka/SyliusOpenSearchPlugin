<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Search\Facet;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlock;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\QueryStringHelper;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type\FacetViewContext;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type\PriceFacetType;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type\StockFacetType;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use PHPUnit\Framework\TestCase;
use Tests\AKAWAKA\SyliusOpenSearchPlugin\Support\FacetTypes;

final class FacetTypeTitleTest extends TestCase
{
    public function test_the_price_block_displays_the_title_set_in_the_administration(): void
    {
        $type = new PriceFacetType(FacetTypes::translator(), new QueryStringHelper());

        self::assertSame('akawaka_sylius_open_search.ui.price', $this->title($type, ['min' => 1000, 'max' => 5000], null));
        self::assertSame('Budget', $this->title($type, ['min' => 1000, 'max' => 5000], 'Budget'));
    }

    public function test_the_stock_block_displays_the_title_set_in_the_administration(): void
    {
        $type = new StockFacetType(FacetTypes::translator(), new QueryStringHelper());

        self::assertSame('akawaka_sylius_open_search.ui.availability', $this->title($type, ['count' => 3], null));
        self::assertSame('In stock', $this->title($type, ['count' => 3], 'In stock'));
    }

    /** @param array<string, mixed> $facet */
    private function title(PriceFacetType|StockFacetType $type, array $facet, ?string $title): ?string
    {
        $block = new FacetBlock();
        $block->setTitle($title);

        $view = $type->buildView(new FacetViewContext($block, $facet, new SearchCriteria('WEB', 'en_US'), [], null, 'en_US'));

        return $view['title'] ?? null;
    }
}
