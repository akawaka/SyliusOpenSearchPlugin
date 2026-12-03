<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Sort;

use AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Attribute\AsSort;

/** The sorts, found by the key of the `sort` query parameter. */
final class SortRegistry
{
    public const DEFAULT_SEARCH = 'relevance';

    public const DEFAULT_TAXON = 'position';

    /** @var array<string, array{handler: SortInterface, attribute: AsSort}>|null */
    private ?array $sorts = null;

    /** @param iterable<SortInterface> $handlers */
    public function __construct(private readonly iterable $handlers)
    {
    }

    public function has(string $key): bool
    {
        return isset($this->getSorts()[$key]);
    }

    public function get(string $key): SortInterface
    {
        return ($this->getSorts()[$key] ?? throw new \InvalidArgumentException(sprintf('Unknown sort "%s". Known sorts: %s.', $key, implode(', ', array_keys($this->getSorts())))))['handler'];
    }

    public function getDefault(?string $taxonScope): string
    {
        return null === $taxonScope ? self::DEFAULT_SEARCH : self::DEFAULT_TAXON;
    }

    /** The requested sort if the page offers it, the default sort of the page otherwise. */
    public function resolve(string $key, ?string $taxonScope): string
    {
        $sort = $this->getSorts()[$key] ?? null;
        if (null !== $sort && (null === $taxonScope ? $sort['attribute']->search : $sort['attribute']->taxon)) {
            return $key;
        }

        return $this->getDefault($taxonScope);
    }

    /**
     * The sorts of the "Sort" menu, highest priority first.
     *
     * @return array<int, array{key: string, label: string, domain: string}>
     */
    public function getMenu(?string $taxonScope): array
    {
        $menu = [];
        foreach ($this->getSorts() as $key => $sort) {
            if (null === $taxonScope ? $sort['attribute']->search : $sort['attribute']->taxon) {
                $menu[] = ['key' => $key, 'label' => $sort['attribute']->label, 'domain' => $sort['attribute']->translationDomain];
            }
        }

        return $menu;
    }

    /** @return array<string, array{handler: SortInterface, attribute: AsSort}> */
    private function getSorts(): array
    {
        if (null !== $this->sorts) {
            return $this->sorts;
        }

        $sorts = [];
        foreach ($this->handlers as $handler) {
            $attribute = AsSort::of($handler);
            if (isset($sorts[$attribute->key])) {
                throw new \LogicException(sprintf('The sort "%s" is declared by "%s" and "%s": each sort must have a single owner.', $attribute->key, $sorts[$attribute->key]['handler']::class, $handler::class));
            }

            $sorts[$attribute->key] = ['handler' => $handler, 'attribute' => $attribute];
        }

        // Stable sort: equal priorities keep their registration order.
        $positions = array_flip(array_keys($sorts));
        uksort($sorts, static fn (string $a, string $b): int => [$sorts[$b]['attribute']->priority, $positions[$a]] <=> [$sorts[$a]['attribute']->priority, $positions[$b]]);

        return $this->sorts = $sorts;
    }
}
