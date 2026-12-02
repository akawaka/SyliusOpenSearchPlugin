<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Entity;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\SearchSynonym;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

final class SearchSynonymTest extends TestCase
{
    public function test_terms_without_targets_are_interchangeable(): void
    {
        $synonym = $this->synonym('  Sweater ,pullover,  Jumper  ,sweater');

        self::assertSame(['sweater', 'pullover', 'jumper'], $synonym->getTermList());
        self::assertSame(['sweater, pullover, jumper'], $synonym->toRules());
    }

    public function test_terms_with_targets_also_search_the_targets_without_the_reverse(): void
    {
        $synonym = $this->synonym('tee, tshirt', 'T-Shirt');

        self::assertSame(['tee => tee, t-shirt', 'tshirt => tshirt, t-shirt'], $synonym->toRules());
    }

    public function test_multi_word_terms_are_kept_and_spaces_collapsed(): void
    {
        self::assertSame(['hoodie => hoodie, hooded sweatshirt'], $this->synonym('hoodie', 'hooded   sweatshirt')->toRules());
    }

    public function test_a_single_term_without_targets_makes_no_rule(): void
    {
        self::assertSame([], $this->synonym('lonely')->toRules());
    }

    public function test_blank_targets_are_stored_as_null(): void
    {
        $synonym = $this->synonym('a, b', '   ');

        self::assertNull($synonym->getTargets());
    }

    public function test_it_applies_to_every_channel_and_locale_by_default(): void
    {
        self::assertTrue($this->synonym('a, b')->appliesTo('WEB', 'fr_FR'));
    }

    public function test_it_can_be_scoped_to_a_channel_and_a_locale(): void
    {
        $synonym = $this->synonym('a, b');
        $synonym->setChannelCode('WEB');
        $synonym->setLocaleCode('fr_FR');

        self::assertTrue($synonym->appliesTo('WEB', 'fr_FR'));
        self::assertFalse($synonym->appliesTo('MOBILE', 'fr_FR'));
        self::assertFalse($synonym->appliesTo('WEB', 'en_US'));
    }

    public function test_an_empty_scope_means_everything(): void
    {
        $synonym = $this->synonym('a, b');
        $synonym->setChannelCode('');
        $synonym->setLocaleCode('');

        self::assertNull($synonym->getChannelCode());
        self::assertNull($synonym->getLocaleCode());
    }

    /** @dataProvider provideValidSynonyms */
    public function test_valid_synonyms(string $terms, ?string $targets): void
    {
        self::assertSame([], $this->violations($this->synonym($terms, $targets)));
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function provideValidSynonyms(): iterable
    {
        yield 'two terms' => ['pull, sweater', null];
        yield 'one term with a target' => ['tee', 't-shirt'];
        yield 'accents and apostrophe' => ['écharpe, foulard d\'hiver', null];
        yield 'digits and dots' => ['iphone 15, i-phone 15.0', null];
    }

    /** @dataProvider provideInvalidSynonyms */
    public function test_invalid_synonyms(string $terms, ?string $targets, string $expectedMessage): void
    {
        self::assertSame([$expectedMessage], $this->violations($this->synonym($terms, $targets)));
    }

    /** @return iterable<string, array{string, ?string, string}> */
    public static function provideInvalidSynonyms(): iterable
    {
        yield 'one term only' => ['lonely', null, 'akawaka_sylius_open_search.synonym.at_least_two_terms'];
        yield 'only blanks' => [' , ', null, 'akawaka_sylius_open_search.synonym.at_least_two_terms'];
        yield 'rule operator in terms' => ['a => b, c', null, 'akawaka_sylius_open_search.synonym.invalid_term'];
        yield 'comment character' => ['a, #b', null, 'akawaka_sylius_open_search.synonym.invalid_term'];
        yield 'operator in targets' => ['a', 'b => c', 'akawaka_sylius_open_search.synonym.invalid_term'];
    }

    public function test_new_lines_cannot_inject_another_rule(): void
    {
        $synonym = $this->synonym("pull\nsweater, jumper\r\ntop => hack");

        // Whitespace, new lines included, is collapsed into a single space.
        self::assertSame(['pull sweater', 'jumper top => hack'], $synonym->getTermList());
        self::assertNotEmpty($this->violations($synonym), 'the "=>" left in a term is rejected');
        self::assertStringNotContainsString("\n", implode('', $synonym->toRules()));
    }

    public function test_terms_are_required(): void
    {
        self::assertContains('This value should not be blank.', $this->violations($this->synonym('', null)));
    }

    private function synonym(string $terms, ?string $targets = null): SearchSynonym
    {
        $synonym = new SearchSynonym();
        $synonym->setTerms($terms);
        $synonym->setTargets($targets);

        return $synonym;
    }

    /** @return array<int, string> */
    private function violations(SearchSynonym $synonym): array
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        $messages = [];
        foreach ($validator->validate($synonym, null, ['sylius']) as $violation) {
            $messages[] = (string) $violation->getMessage();
        }

        return $messages;
    }
}
