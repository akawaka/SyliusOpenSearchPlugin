<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Document;

use AKAWAKA\SyliusOpenSearchPlugin\Document\ProductDocumentFactory;
use AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor\DocumentFieldContributorInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Document\DocumentContext;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Model\Channel;
use Sylius\Component\Core\Model\ChannelPricing;
use Sylius\Component\Core\Model\Product;
use Sylius\Component\Core\Model\ProductImage;
use Sylius\Component\Core\Model\ProductTaxon;
use Sylius\Component\Core\Model\ProductVariant;
use Sylius\Component\Core\Model\Taxon;
use Sylius\Component\Locale\Model\Locale;
use Sylius\Component\Product\Model\ProductOption;
use Sylius\Component\Product\Model\ProductOptionValue;

final class ProductDocumentFactoryTest extends TestCase
{
    private Channel $channel;

    protected function setUp(): void
    {
        $locale = new Locale();
        $locale->setCode('en_US');

        $this->channel = new Channel();
        $this->channel->setCode('WEB');
        $this->channel->setDefaultLocale($locale);
    }

    public function test_it_builds_a_document_for_a_locale(): void
    {
        $product = $this->createProduct();

        $document = (new ProductDocumentFactory())->create($product, $this->channel, 'en_US');

        self::assertSame('MUG', $document['code']);
        self::assertSame('Red coffee mug', $document['name']);
        self::assertSame('red-coffee-mug', $document['slug']);
        self::assertSame('A big mug.', $document['description']);
        self::assertSame('Big.', $document['short_description']);
        self::assertTrue($document['enabled']);
        self::assertSame(['MUG-S', 'MUG-L'], $document['sku']);
        // The product card shows the first variant: it is the price the filters and the sort use.
        self::assertSame(1200, $document['price']);
        self::assertSame(1200, $document['price_min']);
        self::assertSame(1500, $document['price_max']);
        self::assertSame('mug.jpg', $document['image']);
    }

    public function test_it_generates_a_suggestion_input_for_each_word_of_the_name(): void
    {
        $document = (new ProductDocumentFactory())->create($this->createProduct(), $this->channel, 'en_US');

        self::assertSame(['Red coffee mug', 'coffee mug', 'mug'], $document['suggest']['input']);
    }

    public function test_it_indexes_taxons_with_their_ancestors(): void
    {
        $document = (new ProductDocumentFactory())->create($this->createProduct(), $this->channel, 'en_US');

        self::assertSame(['KITCHEN', 'MUGS'], $document['taxons']);
        self::assertSame('MUGS', $document['main_taxon']);
        self::assertSame(['Kitchen', 'Mugs'], $document['taxon_names']);
    }

    public function test_it_indexes_the_position_of_the_product_in_its_own_taxons(): void
    {
        $document = (new ProductDocumentFactory())->create($this->createProduct(), $this->channel, 'en_US');

        self::assertSame([['taxon' => 'MUGS', 'position' => 3]], $document['taxon_positions']);
    }

    public function test_it_indexes_options_and_stock(): void
    {
        $document = (new ProductDocumentFactory())->create($this->createProduct(), $this->channel, 'en_US');

        self::assertSame([['code' => 'SIZE', 'value' => 'S', 'label' => 'Small']], $document['options']);
        self::assertFalse($document['in_stock']);
    }

    public function test_prices_are_null_without_channel_pricing(): void
    {
        $product = new Product();
        $product->setCurrentLocale('en_US');
        $product->setFallbackLocale('en_US');
        $product->setCode('EMPTY');
        $product->setName('Empty');
        $product->setSlug('empty');

        $document = (new ProductDocumentFactory())->create($product, $this->channel, 'en_US');

        self::assertNull($document['price']);
        self::assertNull($document['price_min']);
        self::assertNull($document['price_max']);
        self::assertSame([], $document['sku']);
    }

    public function test_contributors_are_chained_in_order_and_see_the_previous_fields(): void
    {
        $brand = new class() implements DocumentFieldContributorInterface {
            public function getMapping(): array
            {
                return ['brand' => ['type' => 'keyword']];
            }

            public function contribute(DocumentContext $context, array $document): array
            {
                return [...$document, 'brand' => strtoupper((string) $document['code'])];
            }
        };

        $document = (new ProductDocumentFactory([...\AKAWAKA\SyliusOpenSearchPlugin\Document\DefaultContributors::create(), $brand]))
            ->create($this->createProduct(), $this->channel, 'en_US');

        self::assertSame('MUG', $document['brand']);
        self::assertSame('Red coffee mug', $document['name']);
    }

    private function createProduct(): Product
    {
        $product = new Product();
        $product->setCurrentLocale('en_US');
        $product->setFallbackLocale('en_US');
        $product->setCode('MUG');
        $product->setName('Red coffee mug');
        $product->setSlug('red-coffee-mug');
        $product->setDescription('<p>A big mug.</p>');
        $product->setShortDescription('Big.');
        $product->setEnabled(true);

        $small = $this->createVariant('MUG-S', 1200);
        $option = new ProductOption();
        $option->setCode('SIZE');
        $value = new ProductOptionValue();
        $value->setCode('S');
        $value->setOption($option);
        $value->setCurrentLocale('en_US');
        $value->setFallbackLocale('en_US');
        $value->setValue('Small');
        $small->addOptionValue($value);

        $product->addVariant($small);
        $product->addVariant($this->createVariant('MUG-L', 1500));

        $kitchen = new Taxon();
        $kitchen->setCurrentLocale('en_US');
        $kitchen->setFallbackLocale('en_US');
        $kitchen->setCode('KITCHEN');
        $kitchen->setName('Kitchen');
        $mugs = new Taxon();
        $mugs->setCurrentLocale('en_US');
        $mugs->setFallbackLocale('en_US');
        $mugs->setCode('MUGS');
        $mugs->setName('Mugs');
        $mugs->setParent($kitchen);

        $productTaxon = new ProductTaxon();
        $productTaxon->setTaxon($mugs);
        $productTaxon->setPosition(3);
        $product->addProductTaxon($productTaxon);
        $product->setMainTaxon($mugs);

        $image = new ProductImage();
        $image->setType('main');
        $image->setPath('mug.jpg');
        $product->addImage($image);

        return $product;
    }

    private function createVariant(string $code, int $price): ProductVariant
    {
        $variant = new ProductVariant();
        $variant->setCode($code);
        $variant->setTracked(true);
        $variant->setOnHand(0);

        $pricing = new ChannelPricing();
        $pricing->setChannelCode('WEB');
        $pricing->setPrice($price);
        $variant->addChannelPricing($pricing);

        return $variant;
    }
}
