<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\DependencyInjection\Compiler;

use AKAWAKA\SyliusOpenSearchPlugin\Document\Attribute\AsDocumentFieldContributor;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Merges the search boosts declared by the contributors with the "search.fields"
 * configuration, which has the last word (a boost of 0 removes a field).
 */
final class DocumentContributorPass implements CompilerPassInterface
{
    private const FIELDS_PARAMETER = 'akawaka_sylius_open_search.search.fields';

    public function process(ContainerBuilder $container): void
    {
        $boosts = [];
        $services = $container->findTaggedServiceIds(AsDocumentFieldContributor::TAG);
        // Highest priority first: the first contributor declaring a field wins.
        uasort($services, static fn (array $a, array $b): int => ($b[0]['priority'] ?? 0) <=> ($a[0]['priority'] ?? 0));

        foreach (array_keys($services) as $id) {
            $class = $container->getDefinition($id)->getClass();
            if (null === $class || !class_exists($class)) {
                continue;
            }

            foreach ((new \ReflectionClass($class))->getAttributes(AsDocumentFieldContributor::class) as $attribute) {
                foreach ($attribute->newInstance()->searchBoost as $field => $boost) {
                    $boosts[$field] ??= (float) $boost;
                }
            }
        }

        /** @var array<string, float|int> $configured */
        $configured = $container->getParameter(self::FIELDS_PARAMETER);
        $fields = array_filter(
            array_replace($boosts, $configured),
            static fn (float|int $boost): bool => $boost > 0,
        );

        $container->setParameter(self::FIELDS_PARAMETER, $fields);
        $container->setParameter('akawaka_sylius_open_search.search', array_replace(
            (array) $container->getParameter('akawaka_sylius_open_search.search'),
            ['fields' => $fields],
        ));
    }
}
