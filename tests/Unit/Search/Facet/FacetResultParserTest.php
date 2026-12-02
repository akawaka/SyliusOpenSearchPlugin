<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Search\Facet;

use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetDefinition;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetResultParser;
use Tests\AKAWAKA\SyliusOpenSearchPlugin\Support\FacetTypes;
use PHPUnit\Framework\TestCase;

final class FacetResultParserTest extends TestCase
{
    public function test_it_parses_every_type_of_facet(): void
    {
        $facets = [
            new FacetDefinition('0', FacetDefinition::TYPE_TAXON),
            new FacetDefinition('1', FacetDefinition::TYPE_PRICE),
            new FacetDefinition('2', FacetDefinition::TYPE_STOCK),
            new FacetDefinition('3', FacetDefinition::TYPE_OPTION, 'color'),
            new FacetDefinition('4', FacetDefinition::TYPE_ATTRIBUTE, 'material'),
        ];

        $parsed = (new FacetResultParser(FacetTypes::registry()))->parse($facets, [
            'facet_0' => ['values' => ['buckets' => [['key' => 'mugs', 'doc_count' => 2], ['key' => 'tea', 'doc_count' => 1]]]],
            'facet_1' => ['min' => ['value' => 500.0], 'max' => ['value' => 1500.0]],
            'facet_2' => ['in_stock' => ['doc_count' => 4]],
            'facet_3' => ['values' => ['code' => ['values' => ['buckets' => [
                ['key' => 'red', 'doc_count' => 3, 'label' => ['buckets' => [['key' => 'Red', 'doc_count' => 3]]]],
            ]]]]],
            'facet_4' => ['values' => ['code' => ['values' => ['buckets' => [['key' => 'steel', 'doc_count' => 1]]]]]],
        ]);

        self::assertSame(['mugs' => 2, 'tea' => 1], $parsed['0']['values']);
        self::assertSame(['min' => 500, 'max' => 1500], $parsed['1']);
        self::assertSame(['count' => 4], $parsed['2']);
        self::assertSame([['value' => 'red', 'label' => 'Red', 'count' => 3]], $parsed['3']['values']);
        self::assertSame([['value' => 'steel', 'label' => 'steel', 'count' => 1]], $parsed['4']['values']);
    }

    public function test_it_copes_with_missing_aggregations(): void
    {
        $parsed = (new FacetResultParser(FacetTypes::registry()))->parse([
            new FacetDefinition('0', FacetDefinition::TYPE_PRICE),
            new FacetDefinition('1', FacetDefinition::TYPE_OPTION, 'color'),
        ], []);

        self::assertSame(['min' => null, 'max' => null], $parsed['0']);
        self::assertSame([], $parsed['1']['values']);
    }
}
