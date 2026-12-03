<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Search\Facet;

use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Attribute\AsFacetType;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetTypeRegistry;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type\AbstractTermsFacetType;
use PHPUnit\Framework\TestCase;
use Tests\AKAWAKA\SyliusOpenSearchPlugin\Support\FacetTypes;

final class FacetTypeRegistryTest extends TestCase
{
    public function test_built_in_types_come_first_in_the_order_of_their_priority(): void
    {
        $registry = FacetTypes::registry(extra: [$this->brand()]);

        self::assertSame(['taxon', 'price', 'stock', 'option', 'attribute', 'brand'], array_keys($registry->all()));
        self::assertTrue($registry->has('brand'));
        self::assertFalse($registry->has('nope'));
    }

    public function test_the_choices_of_the_administration_are_the_labels(): void
    {
        $choices = FacetTypes::registry(extra: [$this->brand()])->getChoices();

        self::assertSame('brand', $choices['app.facet.brand']);
        self::assertSame('taxon', $choices['akawaka_sylius_open_search.facet.type.taxon']);
    }

    public function test_only_the_types_using_it_offer_the_limit(): void
    {
        self::assertSame(['taxon', 'option', 'attribute'], FacetTypes::registry()->getTypesWithLimit());
    }

    public function test_a_type_cannot_have_two_owners(): void
    {
        $this->expectException(\LogicException::class);

        FacetTypes::registry(extra: [$this->brand(), $this->brand()])->all();
    }

    public function test_a_class_without_the_attribute_is_refused(): void
    {
        $this->expectException(\LogicException::class);

        $untagged = new class(FacetTypes::translator(), new \AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\QueryStringHelper()) extends AbstractTermsFacetType {
            protected function getField(): string
            {
                return 'x';
            }

            protected function getParameter(): string
            {
                return 'x';
            }
        };

        (new FacetTypeRegistry([$untagged]))->all();
    }

    public function test_an_unknown_type_is_reported(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        FacetTypes::registry()->get('nope');
    }

    private function brand(): AbstractTermsFacetType
    {
        return new #[AsFacetType(type: 'brand', label: 'app.facet.brand')] class(FacetTypes::translator(), new \AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\QueryStringHelper()) extends AbstractTermsFacetType {
            protected function getField(): string
            {
                return 'brand';
            }

            protected function getParameter(): string
            {
                return 'brand';
            }
        };
    }
}
