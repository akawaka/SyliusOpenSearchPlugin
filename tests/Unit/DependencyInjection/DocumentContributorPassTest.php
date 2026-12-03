<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\DependencyInjection;

use AKAWAKA\SyliusOpenSearchPlugin\DependencyInjection\Compiler\DocumentContributorPass;
use AKAWAKA\SyliusOpenSearchPlugin\Document\Attribute\AsDocumentFieldContributor;
use AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor\DocumentFieldContributorInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Document\DocumentContext;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

final class DocumentContributorPassTest extends TestCase
{
    public function test_boosts_of_the_contributors_are_added_to_the_configured_fields(): void
    {
        $container = $this->createContainer([]);

        (new DocumentContributorPass())->process($container);

        self::assertSame(['name' => 5.0, 'brand' => 3.0], $container->getParameter('akawaka_sylius_open_search.search.fields'));
    }

    public function test_the_configuration_overrides_and_removes_boosts(): void
    {
        $container = $this->createContainer(['brand' => 1.5, 'name' => 0.0, 'color' => 2.0]);

        (new DocumentContributorPass())->process($container);

        self::assertSame(['brand' => 1.5, 'color' => 2.0], $container->getParameter('akawaka_sylius_open_search.search.fields'));
    }

    /** @param array<string, float> $configured */
    private function createContainer(array $configured): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('akawaka_sylius_open_search.search.fields', $configured);
        $container->setParameter('akawaka_sylius_open_search.search', ['fields' => $configured, 'per_page' => 12]);
        $container->setDefinition('brand', (new Definition(BrandContributor::class))->addTag(AsDocumentFieldContributor::TAG, ['priority' => 0]));
        $container->setDefinition('name', (new Definition(NameBoostContributor::class))->addTag(AsDocumentFieldContributor::TAG, ['priority' => 10]));

        return $container;
    }
}

#[AsDocumentFieldContributor(searchBoost: ['brand' => 3.0])]
final class BrandContributor implements DocumentFieldContributorInterface
{
    public function getMapping(): array
    {
        return [];
    }

    public function contribute(DocumentContext $context, array $document): array
    {
        return $document;
    }
}

#[AsDocumentFieldContributor(priority: 10, searchBoost: ['name' => 5.0])]
final class NameBoostContributor implements DocumentFieldContributorInterface
{
    public function getMapping(): array
    {
        return [];
    }

    public function contribute(DocumentContext $context, array $document): array
    {
        return $document;
    }
}
