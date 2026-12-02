<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Search\Facet;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlock;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Attribute\AsFacetType;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetDefinition;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\QueryStringHelper;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type\AbstractTermsFacetType;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type\FacetViewContext;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Tests\AKAWAKA\SyliusOpenSearchPlugin\Support\FacetTypes;

final class AbstractTermsFacetTypeTest extends TestCase
{
    private AbstractTermsFacetType $type;

    protected function setUp(): void
    {
        $this->type = new #[AsFacetType(type: 'brand', label: 'app.facet.brand')] class(FacetTypes::translator(), new QueryStringHelper()) extends AbstractTermsFacetType {
            protected function getField(): string
            {
                return 'brand';
            }

            protected function getParameter(): string
            {
                return 'brand';
            }

            protected function getValueLabel(string $value, string $localeCode): string
            {
                return strtoupper($value);
            }
        };
    }

    public function test_it_reads_the_selection_from_the_query_string(): void
    {
        $request = Request::create('/search', 'GET', ['brand' => ['acme', '', 'acme', 'zen']]);

        self::assertSame(['acme', 'zen'], $this->type->readSelection($request));
        self::assertSame([], $this->type->readSelection(Request::create('/search')));
        self::assertSame(['acme'], $this->type->readSelection(Request::create('/search', 'GET', ['brand' => 'acme'])));
    }

    public function test_the_selection_becomes_a_terms_filter_owned_by_the_facet(): void
    {
        $criteria = new SearchCriteria('WEB', 'en_US', selections: ['brand' => ['acme']]);
        $definition = new FacetDefinition('0', 'brand', limit: 5);

        self::assertSame(['brand' => ['terms' => ['brand' => ['acme']]]], $this->type->buildFilters($criteria));
        self::assertSame('brand', $this->type->getFilterKey($definition));
        self::assertSame([], $this->type->buildFilters(new SearchCriteria('WEB', 'en_US')));
        self::assertSame(['values' => ['terms' => ['field' => 'brand', 'size' => 5]]], $this->type->buildAggregation($definition));
    }

    public function test_it_parses_the_buckets_and_builds_toggling_links(): void
    {
        $facet = $this->type->parse(['values' => ['buckets' => [['key' => 'acme', 'doc_count' => 4], ['key' => 'zen', 'doc_count' => 4], ['key' => 'old', 'doc_count' => 1]]]]);
        self::assertSame(['values' => ['acme' => 4, 'zen' => 4, 'old' => 1]], $facet);

        $criteria = new SearchCriteria('WEB', 'en_US', selections: ['brand' => ['zen']]);
        $view = $this->type->buildView(new FacetViewContext(new FacetBlock(), $facet, $criteria, ['brand' => ['zen'], 'page' => '2'], null, 'en_US'));

        self::assertNotNull($view);
        self::assertSame('app.facet.brand', $view['title']);
        self::assertSame(['ACME', 'ZEN', 'OLD'], array_column($view['values'], 'label'));
        self::assertSame(['brand' => ['zen', 'acme']], $view['values'][0]['query']);
        self::assertArrayNotHasKey('brand', $view['values'][1]['query']);
        self::assertTrue($view['values'][1]['selected']);
    }

    public function test_a_block_title_overrides_the_label_and_no_value_hides_the_block(): void
    {
        $block = new FacetBlock();
        $block->setTitle('Our brands');
        $context = static fn (array $facet, FacetBlock $block): FacetViewContext => new FacetViewContext($block, $facet, new SearchCriteria('WEB', 'en_US'), [], null, 'en_US');

        self::assertNull($this->type->buildView($context(['values' => []], $block)));
        self::assertSame('Our brands', $this->type->buildView($context(['values' => ['acme' => 1]], $block))['title'] ?? null);
    }
}
