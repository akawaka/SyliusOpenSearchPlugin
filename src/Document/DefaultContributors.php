<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Document;

use AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor\AttributeContributor;
use AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor\DescriptionContributor;
use AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor\DocumentFieldContributorInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor\IdentityContributor;
use AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor\ImageContributor;
use AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor\NameContributor;
use AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor\OptionContributor;
use AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor\PriceStockContributor;
use AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor\SkuContributor;
use AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor\TaxonContributor;

/** The contributors shipped with the plugin, for code that is not built by the container (tests). */
final class DefaultContributors
{
    /** @return array<int, DocumentFieldContributorInterface> */
    public static function create(): array
    {
        return [
            new IdentityContributor(),
            new NameContributor(),
            new SkuContributor(),
            new DescriptionContributor(),
            new TaxonContributor(),
            new AttributeContributor(),
            new OptionContributor(),
            new PriceStockContributor(),
            new ImageContributor(),
        ];
    }
}
