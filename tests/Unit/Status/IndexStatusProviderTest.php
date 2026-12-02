<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Status;

use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexDefinitionProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexManager;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexNameProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexTargetProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Status\IndexStatus;
use AKAWAKA\SyliusOpenSearchPlugin\Status\IndexStatusProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Synonym\SynonymProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class IndexStatusProviderTest extends TestCase
{
    public function test_it_reports_each_channel_and_locale(): void
    {
        $targets = $this->createMock(IndexTargetProvider::class);
        $targets->method('getTargets')->willReturn([['WEB', 'en_US'], ['WEB', 'fr_FR'], ['WEB', 'de_DE']]);

        $synonyms = $this->createMock(SynonymProvider::class);
        $synonyms->method('getRules')->willReturn(['a, b']);

        $manager = $this->createMock(IndexManager::class);
        $manager->method('getIndicesBehindAlias')->willReturnMap([
            ['p_web_en_us', ['p_web_en_us_1']],
            ['p_web_fr_fr', ['p_web_fr_fr_1']],
            ['p_web_de_de', []],
        ]);
        $manager->method('countDocuments')->willReturnMap([['p_web_en_us', 42], ['p_web_fr_fr', 7]]);
        $manager->method('getSynonymsHash')->willReturnMap([
            ['p_web_en_us_1', IndexDefinitionProvider::hashSynonyms(['a, b'])],
            ['p_web_fr_fr_1', 'stale'],
        ]);

        [$english, $french, $german] = (new IndexStatusProvider($targets, new IndexNameProvider('p', new MockClock()), $manager, $synonyms))->getStatuses();

        self::assertTrue($english->exists());
        self::assertSame(42, $english->documents);
        self::assertSame(IndexStatus::SYNONYMS_UP_TO_DATE, $english->synonyms);

        self::assertSame(7, $french->documents);
        self::assertSame(IndexStatus::SYNONYMS_OUTDATED, $french->synonyms);

        self::assertFalse($german->exists());
        self::assertNull($german->documents);
        self::assertNull($german->synonyms);
    }
}
