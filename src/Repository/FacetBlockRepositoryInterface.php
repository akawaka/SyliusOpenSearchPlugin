<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Repository;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlockInterface;
use Sylius\Component\Taxonomy\Model\TaxonInterface;
use Sylius\Resource\Doctrine\Persistence\RepositoryInterface;

/** @extends RepositoryInterface<FacetBlockInterface> */
interface FacetBlockRepositoryInterface extends RepositoryInterface
{
    /**
     * Every block (enabled or not) configured for exactly one scope, in display order.
     *
     * @param ?TaxonInterface $taxon null for the default blocks
     *
     * @return array<int, FacetBlockInterface>
     */
    public function findByScope(?TaxonInterface $taxon): array;

    /**
     * The enabled blocks to display for a taxon: the ones of the closest taxon (itself first, then its
     * ancestors) that has some, otherwise the default blocks.
     *
     * @return array<int, FacetBlockInterface>
     */
    public function findForTaxon(?TaxonInterface $taxon): array;
}
