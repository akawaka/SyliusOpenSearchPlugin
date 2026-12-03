<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Support;

use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Attribute\AsFacetType;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\Type\AbstractTermsFacetType;

/** A custom facet type, as an application would write it: the values of a keyword field. */
#[AsFacetType(type: 'collection', label: 'app.facet.collection')]
final class CollectionFacetType extends AbstractTermsFacetType
{
    protected function getField(): string
    {
        return 'taxons';
    }

    protected function getParameter(): string
    {
        return 'collection';
    }
}
