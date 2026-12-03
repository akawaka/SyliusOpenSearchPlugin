<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Integration\Search;

use AKAWAKA\SyliusOpenSearchPlugin\Client\ClientFactory;
use AKAWAKA\SyliusOpenSearchPlugin\Exception\SearchUnavailableException;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexDefinitionProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexManager;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexNameProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetDefinition;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetResultParser;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\QueryStringHelper;
use AKAWAKA\SyliusOpenSearchPlugin\Search\ProductSearcher;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchQueryBuilder;
use OpenSearch\Client;
use Tests\AKAWAKA\SyliusOpenSearchPlugin\Support\CollectionFacetType;
use Tests\AKAWAKA\SyliusOpenSearchPlugin\Support\FacetTypes;
use Tests\AKAWAKA\SyliusOpenSearchPlugin\Support\Sorts;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** Requires a running OpenSearch (see compose.yml); skipped otherwise. */
final class ProductSearcherTest extends TestCase
{
    private Client $client;

    private ProductSearcher $searcher;

    private string $prefix;

    protected function setUp(): void
    {
        $url = getenv('OPENSEARCH_URL') ?: 'http://localhost:9200';
        $this->client = ClientFactory::create(['hosts' => [$url], 'username' => null, 'password' => null, 'ssl_verification' => false]);

        try {
            $this->client->ping() ?: throw new \RuntimeException('no ping');
        } catch (\Throwable) {
            self::markTestSkipped('OpenSearch is not reachable at ' . $url);
        }

        $this->prefix = 'akawaka_test_' . bin2hex(random_bytes(4));
        $names = new IndexNameProvider($this->prefix, new MockClock('2026-12-02 10:00:00'));
        $manager = new IndexManager($this->client, $names, new IndexDefinitionProvider());
        $this->searcher = new ProductSearcher(
            $this->client,
            $names,
            new SearchQueryBuilder(['name' => 5.0, 'sku' => 4.0, 'short_description' => 2.0, 'description' => 1.0], FacetTypes::registry(extra: [new CollectionFacetType(FacetTypes::translator(), new QueryStringHelper())]), Sorts::registry()),
            new FacetResultParser(FacetTypes::registry(extra: [new CollectionFacetType(FacetTypes::translator(), new QueryStringHelper())])),
        );

        $alias = $names->getAlias('WEB', 'en_US');
        $index = $manager->createIndex($alias, 'en_US');
        $manager->bulkIndex($index, [
            '1' => $this->document(1, 'Red coffee mug', 'MUG-RED', 1500, 1200, 1500, ['mugs', 'kitchen'], true, '2026-01-01T00:00:00+00:00', [
                'options' => [['code' => 'color', 'value' => 'red', 'label' => 'Red'], ['code' => 'size', 'value' => 'm', 'label' => 'M']],
                'attributes' => [['code' => 'material', 'name' => 'Material', 'value' => 'ceramic']],
                'taxon_positions' => [['taxon' => 'mugs', 'position' => 2]],
            ]),
            '2' => $this->document(2, 'Green tea pot', 'POT-GREEN', 3000, 3000, 3000, ['teapots', 'kitchen'], true, '2026-02-01T00:00:00+00:00', [
                'options' => [['code' => 'color', 'value' => 'green', 'label' => 'Green']],
                'attributes' => [['code' => 'material', 'name' => 'Material', 'value' => 'steel']],
            ]),
            '3' => $this->document(3, 'Blue coffee cup', 'CUP-BLUE', 500, 500, 500, ['mugs', 'kitchen'], false, '2026-03-01T00:00:00+00:00', [
                'options' => [['code' => 'color', 'value' => 'blue', 'label' => 'Blue'], ['code' => 'size', 'value' => 'm', 'label' => 'M']],
                'attributes' => [['code' => 'material', 'name' => 'Material', 'value' => 'ceramic']],
                'taxon_positions' => [['taxon' => 'mugs', 'position' => 1]],
            ]),
            '4' => $this->document(4, 'Coffee grinder', 'GRIND-1', null, null, null, ['appliances'], true, '2026-04-01T00:00:00+00:00'),
        ]);
        $manager->refresh($index);
        $manager->switchAlias($alias, $index);
    }

    protected function tearDown(): void
    {
        if (isset($this->client)) {
            $this->client->indices()->delete(['index' => $this->prefix . '_*', 'ignore_unavailable' => true]);
        }
    }

    public function test_it_finds_products_despite_typos(): void
    {
        self::assertSame([1], $this->ids('cofee mug'));
        self::assertSame([2], $this->ids('tea pott'));
    }

    public function test_it_finds_products_by_sku_and_partial_words(): void
    {
        self::assertSame([2], $this->ids('POT-GREEN'));
        self::assertSame([2], $this->ids('pot-green'));
        self::assertSame([2], $this->ids('gre'));
    }

    public function test_every_word_must_match(): void
    {
        self::assertEqualsCanonicalizing([1, 3, 4], $this->ids('coffee'));
        self::assertSame([1], $this->ids('coffee mug'));
    }

    public function test_it_returns_every_product_for_an_empty_query_newest_first(): void
    {
        self::assertSame([4, 3, 2, 1], $this->ids('', SearchCriteria::SORT_NEWEST));
    }

    public function test_sorting(): void
    {
        self::assertSame([3, 1, 2, 4], $this->ids('', SearchCriteria::SORT_PRICE_ASC), 'products without price come last');
        self::assertSame([2, 1, 3, 4], $this->ids('', SearchCriteria::SORT_PRICE_DESC));
        self::assertSame([3, 4, 2, 1], $this->ids('', SearchCriteria::SORT_NAME_ASC));
    }

    public function test_price_range_applies_to_the_price_displayed_on_the_product(): void
    {
        $criteria = new SearchCriteria('WEB', 'en_US', priceMin: 1400, priceMax: 2500);

        self::assertSame([1], $this->searcher->search($criteria)->productIds);
    }

    public function test_a_cheaper_variant_that_is_not_displayed_does_not_match_the_price_range(): void
    {
        // The red mug has a variant at 12.00, but its card shows 15.00.
        $criteria = new SearchCriteria('WEB', 'en_US', priceMax: 1300);

        self::assertSame([3], $this->searcher->search($criteria)->productIds);
    }

    public function test_in_stock_filter(): void
    {
        $criteria = new SearchCriteria('WEB', 'en_US', 'coffee', inStockOnly: true);

        self::assertEqualsCanonicalizing([1, 4], $this->searcher->search($criteria)->productIds);
    }

    public function test_a_custom_facet_type_filters_and_counts_like_the_built_in_ones(): void
    {
        $result = $this->searcher->search(new SearchCriteria(
            'WEB',
            'en_US',
            facets: [new FacetDefinition('c', 'collection', limit: 50)],
            selections: ['collection' => ['teapots']],
        ));

        self::assertSame([2], $result->productIds);
        // The facet ignores its own selection: the other collections are still listed.
        self::assertEquals(['kitchen' => 3, 'mugs' => 2, 'teapots' => 1, 'appliances' => 1], $result->facets['c']['values']);
    }

    public function test_taxon_filter_keeps_sibling_taxons_in_the_facets(): void
    {
        $result = $this->searcher->search(new SearchCriteria('WEB', 'en_US', taxons: ['teapots'], facets: [new FacetDefinition('t', FacetDefinition::TYPE_TAXON, limit: 50)]));

        self::assertSame([2], $result->productIds);
        self::assertSame(1, $result->total);
        self::assertEquals(['kitchen' => 3, 'mugs' => 2, 'teapots' => 1, 'appliances' => 1], $result->facets['t']['values']);
    }

    public function test_taxon_facet_only_counts_the_requested_taxons(): void
    {
        $result = $this->searcher->search(new SearchCriteria('WEB', 'en_US', taxonScope: 'kitchen', facets: [
            new FacetDefinition('t', FacetDefinition::TYPE_TAXON, include: ['mugs', 'teapots', 'appliances']),
        ]));

        self::assertSame(3, $result->total);
        self::assertEquals(['mugs' => 2, 'teapots' => 1], $result->facets['t']['values']);
    }

    public function test_option_facet_keeps_the_values_of_its_own_selection_but_not_the_other_filters(): void
    {
        $facets = [
            new FacetDefinition('color', FacetDefinition::TYPE_OPTION, 'color'),
            new FacetDefinition('size', FacetDefinition::TYPE_OPTION, 'size'),
            new FacetDefinition('stock', FacetDefinition::TYPE_STOCK),
        ];
        $result = $this->searcher->search(new SearchCriteria('WEB', 'en_US', options: ['color' => ['red'], 'size' => ['m']], facets: $facets));

        self::assertSame([1], $result->productIds);
        self::assertEquals([
            ['value' => 'blue', 'label' => 'Blue', 'count' => 1],
            ['value' => 'red', 'label' => 'Red', 'count' => 1],
        ], $this->sortByValue($result->facets['color']['values']), 'the size selection narrows the colors, the color selection does not');
        self::assertEquals([['value' => 'm', 'label' => 'M', 'count' => 1]], $result->facets['size']['values'], 'only the red products have the other sizes');
        self::assertSame(['count' => 1], $result->facets['stock']);
    }

    public function test_attribute_facet(): void
    {
        $result = $this->searcher->search(new SearchCriteria('WEB', 'en_US', attributes: ['material' => ['steel']], facets: [
            new FacetDefinition('material', FacetDefinition::TYPE_ATTRIBUTE, 'material'),
        ]));

        self::assertSame([2], $result->productIds);
        self::assertEquals([
            ['value' => 'ceramic', 'label' => 'ceramic', 'count' => 2],
            ['value' => 'steel', 'label' => 'steel', 'count' => 1],
        ], $result->facets['material']['values']);
    }

    public function test_price_facet_gives_the_bounds_of_the_other_filters_results(): void
    {
        $result = $this->searcher->search(new SearchCriteria('WEB', 'en_US', priceMin: 2000, taxons: ['mugs'], facets: [new FacetDefinition('p', FacetDefinition::TYPE_PRICE)]));

        self::assertSame([], $result->productIds);
        self::assertSame(['min' => 500, 'max' => 1500], $result->facets['p']);
    }

    public function test_position_sort_inside_a_taxon(): void
    {
        $result = $this->searcher->search(new SearchCriteria('WEB', 'en_US', sort: SearchCriteria::SORT_POSITION, taxonScope: 'mugs'));

        self::assertSame([3, 1], $result->productIds);
    }

    public function test_pagination(): void
    {
        $page1 = $this->searcher->search(new SearchCriteria('WEB', 'en_US', page: 1, perPage: 3, sort: SearchCriteria::SORT_NEWEST));
        $page2 = $this->searcher->search(new SearchCriteria('WEB', 'en_US', page: 2, perPage: 3, sort: SearchCriteria::SORT_NEWEST));

        self::assertSame([4, 3, 2], $page1->productIds);
        self::assertSame([1], $page2->productIds);
        self::assertSame(4, $page2->total);
        self::assertSame(2, $page2->getPageCount());
    }

    public function test_it_reports_an_unavailable_search_engine(): void
    {
        $this->expectException(SearchUnavailableException::class);

        (new ProductSearcher(
            $this->client,
            new IndexNameProvider('does_not_exist', new MockClock()),
            new SearchQueryBuilder(['name' => 1.0], FacetTypes::registry(extra: [new CollectionFacetType(FacetTypes::translator(), new QueryStringHelper())]), Sorts::registry()),
            new FacetResultParser(FacetTypes::registry(extra: [new CollectionFacetType(FacetTypes::translator(), new QueryStringHelper())])),
        ))->search(new SearchCriteria('WEB', 'en_US', 'mug'));
    }

    /**
     * @param array<int, array{value: string, label: string, count: int}> $values
     *
     * @return array<int, array{value: string, label: string, count: int}>
     */
    private function sortByValue(array $values): array
    {
        usort($values, static fn (array $a, array $b): int => $a['value'] <=> $b['value']);

        return $values;
    }

    /** @return array<int, int> */
    private function ids(string $query, string $sort = SearchCriteria::SORT_RELEVANCE): array
    {
        return $this->searcher->search(new SearchCriteria('WEB', 'en_US', $query, sort: $sort))->productIds;
    }

    /**
     * @param array<int, string>   $taxons
     * @param array<string, mixed> $extra  more fields of the document (options, attributes, taxon positions)
     *
     * @return array<string, mixed>
     */
    private function document(int $id, string $name, string $sku, ?int $price, ?int $priceMin, ?int $priceMax, array $taxons, bool $inStock, string $createdAt, array $extra = []): array
    {
        return $extra + [
            'id' => $id,
            'code' => $sku,
            'name' => $name,
            'sku' => [$sku],
            'enabled' => true,
            'in_stock' => $inStock,
            'price' => $price,
            'price_min' => $priceMin,
            'price_max' => $priceMax,
            'taxons' => $taxons,
            'created_at' => $createdAt,
        ];
    }
}
