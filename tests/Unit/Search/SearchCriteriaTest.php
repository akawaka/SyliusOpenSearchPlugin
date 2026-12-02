<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Search;

use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchCriteria;
use PHPUnit\Framework\TestCase;

final class SearchCriteriaTest extends TestCase
{
    public function test_it_sanitizes_its_input(): void
    {
        $criteria = new SearchCriteria('WEB', 'en_US', '  coffee mug ', -4, 5000, 'hack', ['a', '', 'a', 'b']);

        self::assertSame('coffee mug', $criteria->query);
        self::assertSame(1, $criteria->page);
        self::assertSame(100, $criteria->perPage);
        self::assertSame(SearchCriteria::SORT_RELEVANCE, $criteria->sort);
        self::assertSame(['a', 'b'], $criteria->taxons);
    }

    public function test_it_computes_the_offset(): void
    {
        self::assertSame(24, (new SearchCriteria('WEB', 'en_US', page: 3, perPage: 12))->getFrom());
    }

    public function test_it_never_goes_beyond_the_max_result_window(): void
    {
        $criteria = new SearchCriteria('WEB', 'en_US', page: 99999, perPage: 12);

        self::assertLessThanOrEqual(10000, $criteria->getFrom() + $criteria->perPage);
    }
}
