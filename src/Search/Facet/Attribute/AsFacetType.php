<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Attribute;

/**
 * Registers a class implementing FacetTypeInterface as a type of facet block, selectable
 * in the administration under Search > Facets.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class AsFacetType
{
    public const TAG = 'akawaka_sylius_open_search.facet_type';

    /**
     * @param string $type     key stored with the blocks (32 characters at most), e.g. "brand"
     * @param string $label    translation key (domain "messages") of the name shown in the administration
     * @param bool   $limit    whether the administration offers the "maximum values shown" setting
     * @param int    $priority higher priorities come first in the administration
     */
    public function __construct(
        public readonly string $type,
        public readonly string $label,
        public readonly bool $limit = true,
        public readonly int $priority = 0,
    ) {
    }

    /** @param object|class-string $class */
    public static function of(object|string $class): self
    {
        $attributes = (new \ReflectionClass($class))->getAttributes(self::class);
        if ([] === $attributes) {
            throw new \LogicException(sprintf('"%s" must be tagged with #[%s] to be a facet type.', is_object($class) ? $class::class : $class, self::class));
        }

        return $attributes[0]->newInstance();
    }
}
