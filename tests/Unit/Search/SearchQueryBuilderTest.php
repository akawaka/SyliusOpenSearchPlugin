<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Search;

use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchQueryBuilder;
use PHPUnit\Framework\TestCase;

final class SearchQueryBuilderTest extends TestCase
{
    private SearchQueryBuilder $builder;

    protected function setUp(): void
    {
        $this->builder = new SearchQueryBuilder(['name' => 5.0, 'sku' => 4.0, 'description' => 1.0], 'AUTO', 1, 50);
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

    public function test_it_only_searches_enabled_products_and_applies_filters(): void
    {
        $body = $this->builder->build(new SearchCriteria('WEB', 'en_US', priceMin: 1000, priceMax: 5000, inStockOnly: true));

        self::assertSame([
            ['term' => ['enabled' => true]],
            ['range' => ['price_max' => ['gte' => 1000]]],
            ['range' => ['price_min' => ['lte' => 5000]]],
            ['term' => ['in_stock' => true]],
        ], $body['query']['bool']['filter']);
    }

    public function test_taxons_are_a_post_filter_so_the_facet_keeps_sibling_taxons(): void
    {
        $body = $this->builder->build(new SearchCriteria('WEB', 'en_US', taxons: ['mugs', 'tea']));

        self::assertSame(['terms' => ['taxons' => ['mugs', 'tea']]], $body['post_filter']);
        self::assertSame('taxons', $body['aggs']['taxons']['terms']['field']);
        self::assertArrayNotHasKey('post_filter', $this->builder->build(new SearchCriteria('WEB', 'en_US')));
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
        yield 'price asc' => [SearchCriteria::SORT_PRICE_ASC, ['price_min' => ['order' => 'asc', 'missing' => '_last']]];
        yield 'price desc' => [SearchCriteria::SORT_PRICE_DESC, ['price_max' => ['order' => 'desc', 'missing' => '_last']]];
        yield 'newest' => [SearchCriteria::SORT_NEWEST, ['created_at' => 'desc']];
    }
}
