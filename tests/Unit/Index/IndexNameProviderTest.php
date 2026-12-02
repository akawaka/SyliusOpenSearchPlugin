<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Index;

use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexNameProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class IndexNameProviderTest extends TestCase
{
    public function test_it_builds_a_lowercase_alias_per_channel_and_locale(): void
    {
        $provider = new IndexNameProvider('sylius_product', new MockClock());

        self::assertSame('sylius_product_fashion_web_fr_fr', $provider->getAlias('FASHION_WEB', 'fr_FR'));
        self::assertSame('sylius_product_my_channel_en_us', $provider->getAlias('my-channel', 'en_US'));
    }

    public function test_it_builds_a_timestamped_index_name(): void
    {
        $provider = new IndexNameProvider('sylius_product', new MockClock('2026-12-02 15:04:05.123'));

        self::assertSame('sylius_product_web_en_us_20261202150405123', $provider->createIndexName('sylius_product_web_en_us'));
    }
}
