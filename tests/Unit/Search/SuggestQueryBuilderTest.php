<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Search;

use AKAWAKA\SyliusOpenSearchPlugin\Search\SuggestQueryBuilder;
use PHPUnit\Framework\TestCase;

final class SuggestQueryBuilderTest extends TestCase
{
    public function test_it_builds_one_request_for_products_and_terms(): void
    {
        $body = (new SuggestQueryBuilder(4, 6, 'AUTO', 1))->build('cof');

        self::assertSame(4, $body['size']);
        self::assertFalse($body['_source']);
        self::assertSame('cof', $body['query']['bool']['must'][0]['bool']['should'][0]['match']['name.autocomplete']['query']);
        self::assertSame('AUTO', $body['query']['bool']['must'][0]['bool']['should'][1]['match']['name']['fuzziness']);
        self::assertSame([['term' => ['enabled' => true]]], $body['query']['bool']['filter']);
        self::assertSame('cof', $body['suggest']['terms']['prefix']);
        self::assertSame(6, $body['suggest']['terms']['completion']['size']);
        self::assertTrue($body['suggest']['terms']['completion']['skip_duplicates']);
    }

    public function test_term_suggestions_can_be_disabled(): void
    {
        self::assertArrayNotHasKey('suggest', (new SuggestQueryBuilder(5, 0))->build('cof'));
    }
}
