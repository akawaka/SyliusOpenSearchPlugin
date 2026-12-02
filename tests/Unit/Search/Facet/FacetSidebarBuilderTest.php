<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Search\Facet;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlock;
use AKAWAKA\SyliusOpenSearchPlugin\Repository\FacetBlockRepositoryInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetDefinition;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetSidebarBuilder;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchResult;
use Tests\AKAWAKA\SyliusOpenSearchPlugin\Support\FacetTypes;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Product\Model\ProductAttributeInterface;
use Sylius\Component\Product\Model\ProductOptionInterface;
use Sylius\Component\Taxonomy\Model\TaxonInterface;
use Sylius\Resource\Doctrine\Persistence\RepositoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class FacetSidebarBuilderTest extends TestCase
{
    /** @var FacetBlockRepositoryInterface&MockObject */
    private FacetBlockRepositoryInterface $blocks;

    private FacetSidebarBuilder $builder;

    protected function setUp(): void
    {
        $this->blocks = $this->createMock(FacetBlockRepositoryInterface::class);
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $this->builder = new FacetSidebarBuilder($this->blocks, FacetTypes::registry(
            $this->createMock(RepositoryInterface::class),
            $this->createMock(RepositoryInterface::class),
            $this->createMock(RepositoryInterface::class),
            $translator,
        ));
    }

    public function test_without_any_configuration_it_offers_categories_price_and_stock(): void
    {
        $this->blocks->method('findForTaxon')->willReturn([]);
        $this->blocks->method('findByScope')->willReturn([]);

        $types = array_map(static fn (FacetBlock $block): ?string => $block->getType(), $this->builder->getBlocks(null));

        self::assertSame(['taxon', 'price', 'stock'], $types);
    }

    public function test_a_taxon_whose_blocks_are_all_disabled_shows_nothing(): void
    {
        $this->blocks->method('findForTaxon')->willReturn([]);
        $this->blocks->method('findByScope')->willReturn([new FacetBlock()]);

        self::assertSame([], $this->builder->getBlocks($this->createMock(TaxonInterface::class)));
    }

    public function test_definitions_follow_the_blocks(): void
    {
        $option = new FacetBlock();
        $option->setType(FacetDefinition::TYPE_OPTION);
        $option->setOptionCode('color');
        $option->setLimit(7);

        $definitions = $this->builder->getDefinitions([$option], null);

        self::assertSame('color', $definitions[0]->code);
        self::assertSame(7, $definitions[0]->limit);
        self::assertSame('option:color', FacetTypes::registry()->get('option')->getFilterKey($definitions[0]));
    }

    public function test_option_values_toggle_and_keep_the_other_choices(): void
    {
        $block = new FacetBlock();
        $block->setType(FacetDefinition::TYPE_OPTION);
        $block->setOptionCode('color');
        $result = new SearchResult([], 3, 1, 12, ['0' => ['values' => [
            ['value' => 'red', 'label' => 'Red', 'count' => 2],
            ['value' => 'blue', 'label' => 'Blue', 'count' => 1],
        ]]]);
        $criteria = new SearchCriteria('WEB', 'en_US', options: ['color' => ['red']]);

        $views = $this->builder->buildViews(
            [$block],
            $result,
            $criteria,
            ['sort' => 'newest', 'page' => '3', 'option' => ['color' => ['red']]],
            null,
            'en_US',
        );

        [$red, $blue] = $views[0]['values'];
        self::assertTrue($red['selected']);
        self::assertArrayNotHasKey('option', $red['query']);
        self::assertArrayNotHasKey('page', $red['query']);
        self::assertSame('newest', $red['query']['sort']);
        self::assertFalse($blue['selected']);
        self::assertSame(['red', 'blue'], $blue['query']['option']['color']);
    }

    public function test_a_price_facet_without_products_is_hidden(): void
    {
        $block = new FacetBlock();
        $block->setType(FacetDefinition::TYPE_PRICE);
        $result = new SearchResult([], 0, 1, 12, ['0' => ['min' => null, 'max' => null]]);

        self::assertSame([], $this->builder->buildViews([$block], $result, new SearchCriteria('WEB', 'en_US'), [], null, 'en_US'));
    }

    public function test_each_view_uses_the_template_of_its_type_or_the_default_one(): void
    {
        $price = new FacetBlock();
        $price->setType(FacetDefinition::TYPE_PRICE);
        $stock = new FacetBlock();
        $stock->setType(FacetDefinition::TYPE_STOCK);

        $result = new SearchResult([], 3, 1, 12, ['0' => ['min' => 1000, 'max' => 3000], '1' => ['count' => 2]]);
        $views = $this->builder->buildViews([$price, $stock], $result, new SearchCriteria('WEB', 'en_US'), [], null, 'en_US');

        self::assertSame('@AKAWAKASyliusOpenSearchPlugin/shop/shared/facets/price.html.twig', $views[0]['template']);
        self::assertSame('@AKAWAKASyliusOpenSearchPlugin/shop/shared/facets/values.html.twig', $views[1]['template']);
    }
}
