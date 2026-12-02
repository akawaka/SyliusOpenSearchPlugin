<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Search;

use AKAWAKA\SyliusOpenSearchPlugin\Search\ClosedIndexRetry;
use OpenSearch\Common\Exceptions\BadRequest400Exception;
use OpenSearch\Common\Exceptions\Missing404Exception;
use PHPUnit\Framework\TestCase;

final class ClosedIndexRetryTest extends TestCase
{
    private const CLOSED = '{"error":{"type":"index_closed_exception","reason":"closed"}}';

    public function test_it_retries_while_the_index_is_closed(): void
    {
        $calls = 0;

        $result = (new ClosedIndexRetry(4, 0))->call(function () use (&$calls): string {
            if (++$calls < 3) {
                throw new BadRequest400Exception(self::CLOSED);
            }

            return 'answer';
        });

        self::assertSame('answer', $result);
        self::assertSame(3, $calls);
    }

    public function test_it_gives_up_after_the_allowed_attempts(): void
    {
        $calls = 0;

        try {
            (new ClosedIndexRetry(3, 0))->call(function () use (&$calls): void {
                ++$calls;

                throw new BadRequest400Exception(self::CLOSED);
            });
            self::fail('The exception must be rethrown.');
        } catch (BadRequest400Exception) {
            self::assertSame(3, $calls);
        }
    }

    public function test_it_does_not_retry_other_bad_requests(): void
    {
        $calls = 0;

        try {
            (new ClosedIndexRetry(4, 0))->call(function () use (&$calls): void {
                ++$calls;

                throw new BadRequest400Exception('{"error":{"type":"parsing_exception"}}');
            });
            self::fail('The exception must be rethrown.');
        } catch (BadRequest400Exception) {
            self::assertSame(1, $calls);
        }
    }

    public function test_it_does_not_retry_other_errors(): void
    {
        $calls = 0;

        try {
            (new ClosedIndexRetry(4, 0))->call(function () use (&$calls): void {
                ++$calls;

                throw new Missing404Exception('index_not_found_exception');
            });
            self::fail('The exception must be rethrown.');
        } catch (Missing404Exception) {
            self::assertSame(1, $calls);
        }
    }
}
