<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Synonym;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\SearchSynonym;
use AKAWAKA\SyliusOpenSearchPlugin\Repository\SearchSynonymRepositoryInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Synonym\SynonymProvider;
use PHPUnit\Framework\TestCase;

final class SynonymProviderTest extends TestCase
{
    public function test_it_returns_the_sorted_deduplicated_rules_of_an_index(): void
    {
        $provider = $this->provider([
            $this->synonym('pull, sweater'),
            $this->synonym('a, b'),
            $this->synonym('pull, sweater'),
            $this->synonym('tee', 't-shirt'),
        ]);

        self::assertSame(['a, b', 'pull, sweater', 'tee => tee, t-shirt'], $provider->getRules('WEB', 'en_US'));
    }

    public function test_it_only_returns_the_rules_of_the_channel_and_locale(): void
    {
        $provider = $this->provider([
            $this->synonym('everywhere, anywhere'),
            $this->synonym('french, français', null, null, 'fr_FR'),
            $this->synonym('mobile, phone', null, 'MOBILE'),
            $this->synonym('web fr, web français', null, 'WEB', 'fr_FR'),
        ]);

        self::assertSame(['everywhere, anywhere', 'french, français', 'web fr, web français'], $provider->getRules('WEB', 'fr_FR'));
        self::assertSame(['everywhere, anywhere'], $provider->getRules('WEB', 'en_US'));
        self::assertSame(['everywhere, anywhere', 'mobile, phone'], $provider->getRules('MOBILE', 'en_US'));
    }

    public function test_it_returns_nothing_without_synonyms(): void
    {
        self::assertSame([], $this->provider([])->getRules('WEB', 'en_US'));
    }

    /** @param array<int, SearchSynonym> $synonyms */
    private function provider(array $synonyms): SynonymProvider
    {
        $repository = $this->createMock(SearchSynonymRepositoryInterface::class);
        $repository->method('findEnabled')->willReturn($synonyms);

        return new SynonymProvider($repository);
    }

    private function synonym(string $terms, ?string $targets = null, ?string $channel = null, ?string $locale = null): SearchSynonym
    {
        $synonym = new SearchSynonym();
        $synonym->setTerms($terms);
        $synonym->setTargets($targets);
        $synonym->setChannelCode($channel);
        $synonym->setLocaleCode($locale);

        return $synonym;
    }
}
