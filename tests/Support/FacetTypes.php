<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Support;

use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetTypeRegistry;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\QueryStringHelper;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type\AttributeFacetType;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type\OptionFacetType;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type\PriceFacetType;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type\StockFacetType;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type\TaxonFacetType;
use Sylius\Resource\Doctrine\Persistence\RepositoryInterface;
use Sylius\Resource\Model\ResourceInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** The built-in facet types, for tests that do not build the container. */
final class FacetTypes
{
    /** @param array<int, object> $extra additional facet types */
    public static function registry(?RepositoryInterface $taxons = null, ?RepositoryInterface $options = null, ?RepositoryInterface $attributes = null, ?TranslatorInterface $translator = null, array $extra = []): FacetTypeRegistry
    {
        $translator ??= self::translator();
        $queryString = new QueryStringHelper();

        return new FacetTypeRegistry([
            new TaxonFacetType($translator, $queryString, $taxons ?? self::repository()),
            new PriceFacetType($translator, $queryString),
            new StockFacetType($translator, $queryString),
            new OptionFacetType($translator, $queryString, $options ?? self::repository()),
            new AttributeFacetType($translator, $queryString, $attributes ?? self::repository()),
            ...$extra,
        ]);
    }

    /** A translator returning the keys. */
    public static function translator(): TranslatorInterface
    {
        return new class() implements TranslatorInterface {
            public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                return $id;
            }

            public function getLocale(): string
            {
                return 'en';
            }
        };
    }

    /** A repository that is never queried: the types only keep it for their own lookups. */
    private static function repository(): RepositoryInterface
    {
        return new class() implements RepositoryInterface {
            public function createPaginator(array $criteria = [], array $sorting = []): iterable
            {
                return [];
            }

            public function add(ResourceInterface $resource): void
            {
            }

            public function remove(ResourceInterface $resource): void
            {
            }

            public function find(mixed $id): ?object
            {
                return null;
            }

            public function findAll(): array
            {
                return [];
            }

            public function findBy(array $criteria, ?array $orderBy = null, ?int $limit = null, ?int $offset = null): array
            {
                return [];
            }

            public function findOneBy(array $criteria): ?object
            {
                return null;
            }

            public function getClassName(): string
            {
                return ResourceInterface::class;
            }
        };
    }
}
