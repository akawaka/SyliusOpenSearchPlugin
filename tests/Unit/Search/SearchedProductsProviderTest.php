<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Search;

use AKAWAKA\SyliusOpenSearchPlugin\Search\SearchedProductsProvider;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Model\Channel;
use Sylius\Component\Core\Model\Product;
use Sylius\Component\Core\Repository\ProductRepositoryInterface;

final class SearchedProductsProviderTest extends TestCase
{
    public function test_it_keeps_the_relevance_order_and_drops_stale_products(): void
    {
        $channel = new Channel();
        $channel->setCode('WEB');
        $other = new Channel();
        $other->setCode('OTHER');

        $first = $this->product(1, true, $channel);
        $second = $this->product(2, true, $channel);
        $disabled = $this->product(3, false, $channel);
        $elsewhere = $this->product(4, true, $other);

        $repository = $this->createMock(ProductRepositoryInterface::class);
        $repository->method('findBy')->with(['id' => [2, 3, 4, 99, 1]])->willReturn([$first, $second, $disabled, $elsewhere]);

        $products = (new SearchedProductsProvider($repository))->getProducts([2, 3, 4, 99, 1], $channel);

        self::assertSame([$second, $first], $products);
    }

    public function test_it_does_not_query_without_ids(): void
    {
        $repository = $this->createMock(ProductRepositoryInterface::class);
        $repository->expects(self::never())->method('findBy');

        self::assertSame([], (new SearchedProductsProvider($repository))->getProducts([], new Channel()));
    }

    private function product(int $id, bool $enabled, Channel $channel): Product
    {
        $product = new class() extends Product {
            public function setId(int $id): void
            {
                $this->id = $id;
            }
        };
        $product->setId($id);
        $product->setEnabled($enabled);
        $product->addChannel($channel);

        return $product;
    }
}
