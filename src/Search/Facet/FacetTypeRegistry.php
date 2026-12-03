<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Facet;

use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Attribute\AsFacetType;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type\FacetTypeInterface;

/** The facet types, found by the key stored with the blocks. */
final class FacetTypeRegistry
{
    /** @var array<string, array{handler: FacetTypeInterface, attribute: AsFacetType}>|null */
    private ?array $types = null;

    /** @param iterable<FacetTypeInterface> $handlers */
    public function __construct(private readonly iterable $handlers)
    {
    }

    public function has(string $type): bool
    {
        return isset($this->getTypes()[$type]);
    }

    public function get(string $type): FacetTypeInterface
    {
        return ($this->getTypes()[$type] ?? throw new \InvalidArgumentException(sprintf('Unknown facet type "%s". Known types: %s.', $type, implode(', ', array_keys($this->getTypes())))))['handler'];
    }

    /** @return array<string, FacetTypeInterface> by type, highest priority first */
    public function all(): array
    {
        return array_map(static fn (array $type): FacetTypeInterface => $type['handler'], $this->getTypes());
    }

    /** @return array<string, string> translation key of the label => type */
    public function getChoices(): array
    {
        $choices = [];
        foreach ($this->getTypes() as $type => $definition) {
            $choices[$definition['attribute']->label] = $type;
        }

        return $choices;
    }

    /** @return array<int, string> the types offering the "maximum values shown" setting */
    public function getTypesWithLimit(): array
    {
        return array_keys(array_filter($this->getTypes(), static fn (array $type): bool => $type['attribute']->limit));
    }

    /** @return array<string, array{handler: FacetTypeInterface, attribute: AsFacetType}> */
    private function getTypes(): array
    {
        if (null !== $this->types) {
            return $this->types;
        }

        $types = [];
        foreach ($this->handlers as $handler) {
            $attribute = AsFacetType::of($handler);
            if (isset($types[$attribute->type])) {
                throw new \LogicException(sprintf('The facet type "%s" is declared by "%s" and "%s": each type must have a single owner.', $attribute->type, $types[$attribute->type]['handler']::class, $handler::class));
            }
            if (strlen($attribute->type) > 32) {
                throw new \LogicException(sprintf('The facet type "%s" of "%s" is longer than 32 characters.', $attribute->type, $handler::class));
            }

            $types[$attribute->type] = ['handler' => $handler, 'attribute' => $attribute];
        }

        // Stable sort: equal priorities keep their registration order.
        $positions = array_flip(array_keys($types));
        uksort($types, static fn (string $a, string $b): int => [$types[$b]['attribute']->priority, $positions[$a]] <=> [$types[$a]['attribute']->priority, $positions[$b]]);

        return $this->types = $types;
    }
}
