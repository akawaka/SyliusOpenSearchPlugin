<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Entity;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlock;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetDefinition;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

final class FacetBlockTest extends TestCase
{
    /** @dataProvider provideInvalidBlocks */
    public function test_an_option_or_attribute_block_needs_its_code(string $type, string $path): void
    {
        $block = new FacetBlock();
        $block->setType($type);

        $violations = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()->validate($block, null, ['sylius']);

        self::assertCount(1, $violations);
        self::assertSame($path, $violations[0]->getPropertyPath());
    }

    /** @return iterable<string, array{string, string}> */
    public static function provideInvalidBlocks(): iterable
    {
        yield 'option' => [FacetDefinition::TYPE_OPTION, 'optionCode'];
        yield 'attribute' => [FacetDefinition::TYPE_ATTRIBUTE, 'attributeCode'];
    }

    public function test_other_blocks_need_nothing_more(): void
    {
        foreach ([FacetDefinition::TYPE_TAXON, FacetDefinition::TYPE_PRICE, FacetDefinition::TYPE_STOCK] as $type) {
            $block = new FacetBlock();
            $block->setType($type);

            self::assertCount(0, Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()->validate($block, null, ['sylius']));
        }
    }

    public function test_it_cleans_its_text_fields(): void
    {
        $block = new FacetBlock();
        $block->setTitle('  ');
        $block->setOptionCode('');
        $block->setMode('nonsense');

        self::assertNull($block->getTitle());
        self::assertNull($block->getOptionCode());
        self::assertSame('auto', $block->getMode());
    }
}
