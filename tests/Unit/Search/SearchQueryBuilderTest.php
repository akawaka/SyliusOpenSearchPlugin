<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Search;

use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetDefinition;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchQueryBuilder;
use Tests\AKAWAKA\SyliusOpenSearchPlugin\Support\FacetTypes;
use Tests\AKAWAKA\SyliusOpenSearchPlugin\Support\Sorts;
use PHPUnit\Framework\TestCase;

final class SearchQueryBuilderTest extends TestCase
{
    private SearchQueryBuilder $builder;

    protected function setUp(): void
    {
        $this->builder = new SearchQueryBuilder(['name' => 5.0, 'sku' => 4.0, 'description' => 1.0], FacetTypes::registry(), Sorts::registry(), 'AUTO', 1, 50);
    }

    public function test_text_query_is_fuzzy_weighted_and_matches_partial_words(): void
    {
        $body = $this->builder->build(new SearchCriteria('WEB', 'en_US', 'coffe mug'));

        $should = $body['query']['bool']['must'][0]['bool']['should'];
        self::assertSame(['name^5', 'sku^4', 'description^1'], $should[0]['multi_match']['fields']);
        self::assertSame('AUTO', $should[0]['multi_match']['fuzziness']);
        self::assertSame(1, $should[0]['multi_match']['prefix_length']);
        self::assertSame(50, $should[0]['multi_match']['max_expansions']);
        self::assertSame('coffe mug', $should[1]['match']['name.autocomplete']['query']);
        self::assertSame(1, $body['query']['bool']['must'][0]['bool']['minimum_should_match']);
    }

    public function test_empty_query_matches_everything(): void
    {
        $body = $this->builder->build(new SearchCriteria('WEB', 'en_US'));

        self::assertArrayHasKey('match_all', $body['query']['bool']['must'][0]);
    }

    public function test_it_only_searches_enabled_products_of_the_taxon_scope(): void
    {
        $body = $this->builder->build(new SearchCriteria('WEB', 'en_US', taxonScope: 'mugs'));

        self::assertSame([['term' => ['enabled' => true]], ['term' => ['taxons' => 'mugs']]], $body['query']['bool']['filter']);
        self::assertSame([['term' => ['enabled' => true]]], $this->builder->build(new SearchCriteria('WEB', 'en_US'))['query']['bool']['filter']);
    }

    public function test_facet_selections_are_post_filters(): void
    {
        $body = $this->builder->build(new SearchCriteria(
            'WEB',
            'en_US',
            taxons: ['mugs', 'tea'],
            priceMin: 1000,
            priceMax: 5000,
            inStockOnly: true,
            options: ['color' => ['red', 'blue']],
            attributes: ['material' => ['cotton']],
        ));

        self::assertSame([
            'taxon' => ['terms' => ['taxons' => ['mugs', 'tea']]],
            'price' => ['bool' => ['filter' => [
                ['range' => ['price' => ['gte' => 1000]]],
                ['range' => ['price' => ['lte' => 5000]]],
            ]]],
            'stock' => ['term' => ['in_stock' => true]],
            'option:color' => ['nested' => ['path' => 'options', 'query' => ['bool' => ['filter' => [
                ['term' => ['options.code' => 'color']],
                ['terms' => ['options.value' => ['red', 'blue']]],
            ]]]]],
            'attribute:material' => ['nested' => ['path' => 'attributes', 'query' => ['bool' => ['filter' => [
                ['term' => ['attributes.code' => 'material']],
                ['terms' => ['attributes.value' => ['cotton']]],
            ]]]]],
        ], array_combine(
            ['taxon', 'price', 'stock', 'option:color', 'attribute:material'],
            $body['post_filter']['bool']['filter'],
        ));
        self::assertArrayNotHasKey('post_filter', $this->builder->build(new SearchCriteria('WEB', 'en_US')));
        self::assertArrayNotHasKey('aggs', $this->builder->build(new SearchCriteria('WEB', 'en_US')));
    }

    public function test_a_facet_ignores_its_own_selection_but_not_the_others(): void
    {
        $body = $this->builder->build(new SearchCriteria(
            'WEB',
            'en_US',
            taxons: ['mugs'],
            inStockOnly: true,
            options: ['color' => ['red'], 'size' => ['m']],
            facets: [
                new FacetDefinition('0', FacetDefinition::TYPE_TAXON, include: ['mugs', 'tea']),
                new FacetDefinition('1', FacetDefinition::TYPE_OPTION, 'color', 10),
            ],
        ));

        $taxonFilters = $body['aggs']['facet_0']['filter']['bool']['filter'];
        self::assertSame(['stock', 'option', 'option'], array_map(
            static fn (array $filter): string => isset($filter['term']) ? 'stock' : 'option',
            [$taxonFilters[0], $taxonFilters[1], $taxonFilters[2]],
        ));
        self::assertCount(3, $taxonFilters);
        self::assertSame(['field' => 'taxons', 'size' => 2, 'include' => ['mugs', 'tea']], $body['aggs']['facet_0']['aggs']['values']['terms']);

        $colorFilters = $body['aggs']['facet_1']['filter']['bool']['filter'];
        self::assertCount(3, $colorFilters);
        self::assertSame('size', $colorFilters[2]['nested']['query']['bool']['filter'][0]['term']['options.code'] ?? null);
    }

    public function test_facet_aggregations_by_type(): void
    {
        $body = $this->builder->build(new SearchCriteria('WEB', 'en_US', facets: [
            new FacetDefinition('p', FacetDefinition::TYPE_PRICE),
            new FacetDefinition('s', FacetDefinition::TYPE_STOCK),
            new FacetDefinition('o', FacetDefinition::TYPE_OPTION, 'color', 7),
            new FacetDefinition('a', FacetDefinition::TYPE_ATTRIBUTE, 'material', 5),
            new FacetDefinition('t', FacetDefinition::TYPE_TAXON, limit: 9),
        ]));

        self::assertArrayHasKey('match_all', $body['aggs']['facet_p']['filter']);
        self::assertSame(['min' => ['field' => 'price']], $body['aggs']['facet_p']['aggs']['min']);
        self::assertSame(['max' => ['field' => 'price']], $body['aggs']['facet_p']['aggs']['max']);
        self::assertSame(['term' => ['in_stock' => true]], $body['aggs']['facet_s']['aggs']['in_stock']['filter']);

        $option = $body['aggs']['facet_o']['aggs']['values'];
        self::assertSame('options', $option['nested']['path']);
        self::assertSame(['term' => ['options.code' => 'color']], $option['aggs']['code']['filter']);
        self::assertSame(['field' => 'options.value', 'size' => 7], $option['aggs']['code']['aggs']['values']['terms']);
        self::assertSame('options.label', $option['aggs']['code']['aggs']['values']['aggs']['label']['terms']['field']);

        $attribute = $body['aggs']['facet_a']['aggs']['values'];
        self::assertSame('attributes', $attribute['nested']['path']);
        self::assertSame(['field' => 'attributes.value', 'size' => 5], $attribute['aggs']['code']['aggs']['values']['terms']);
        self::assertArrayNotHasKey('aggs', $attribute['aggs']['code']['aggs']['values']);

        self::assertSame(['field' => 'taxons', 'size' => 9], $body['aggs']['facet_t']['aggs']['values']['terms']);
    }

    public function test_position_sort_orders_by_the_position_inside_the_taxon(): void
    {
        $body = $this->builder->build(new SearchCriteria('WEB', 'en_US', sort: SearchCriteria::SORT_POSITION, taxonScope: 'mugs'));

        self::assertSame(['order' => 'asc', 'nested' => [
            'path' => 'taxon_positions',
            'filter' => ['term' => ['taxon_positions.taxon' => 'mugs']],
        ], 'missing' => '_last'], $body['sort'][0]['taxon_positions.position']);
        self::assertSame('_score', $this->builder->build(new SearchCriteria('WEB', 'en_US', sort: SearchCriteria::SORT_POSITION))['sort'][0]);
    }

    public function test_pagination_and_source(): void
    {
        $body = $this->builder->build(new SearchCriteria('WEB', 'en_US', page: 2, perPage: 10));

        self::assertSame(10, $body['from']);
        self::assertSame(10, $body['size']);
        self::assertFalse($body['_source']);
        self::assertTrue($body['track_total_hits']);
    }

    /** @dataProvider provideSorts */
    public function test_sorting(string $sort, array $expectedFirst): void
    {
        $body = $this->builder->build(new SearchCriteria('WEB', 'en_US', sort: $sort));

        self::assertSame($expectedFirst, $body['sort'][0]);
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function provideSorts(): iterable
    {
        yield 'name asc' => [SearchCriteria::SORT_NAME_ASC, ['name.raw' => 'asc']];
        yield 'name desc' => [SearchCriteria::SORT_NAME_DESC, ['name.raw' => 'desc']];
        yield 'price asc' => [SearchCriteria::SORT_PRICE_ASC, ['price' => ['order' => 'asc', 'missing' => '_last']]];
        yield 'price desc' => [SearchCriteria::SORT_PRICE_DESC, ['price' => ['order' => 'desc', 'missing' => '_last']]];
        yield 'newest' => [SearchCriteria::SORT_NEWEST, ['created_at' => 'desc']];
    }
}
