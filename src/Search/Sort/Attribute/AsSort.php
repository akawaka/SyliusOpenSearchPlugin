<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Sort\Attribute;

/**
 * Registers a class implementing SortInterface as a sort of the search and taxon pages
 * ("Sort" menu, `?sort=<key>`).
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class AsSort
{
    public const TAG = 'akawaka_sylius_open_search.sort';

    /**
     * @param string $key               value of the `sort` query parameter, e.g. "rating_desc"
     * @param string $label             translation key of the name shown in the "Sort" menu
     * @param string $translationDomain translation domain of the label
     * @param bool   $search            whether the search page offers this sort
     * @param bool   $taxon             whether the taxon pages offer this sort
     * @param int    $priority          higher priorities come first in the menu
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $translationDomain = 'messages',
        public readonly bool $search = true,
        public readonly bool $taxon = true,
        public readonly int $priority = 0,
    ) {
    }

    /** @param object|class-string $class */
    public static function of(object|string $class): self
    {
        $attributes = (new \ReflectionClass($class))->getAttributes(self::class);
        if ([] === $attributes) {
            throw new \LogicException(sprintf('"%s" must be tagged with #[%s] to be a sort.', is_object($class) ? $class::class : $class, self::class));
        }

        return $attributes[0]->newInstance();
    }
}
