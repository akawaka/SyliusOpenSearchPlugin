<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Repository;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlockInterface;
use Sylius\Bundle\ResourceBundle\Doctrine\ORM\EntityRepository;
use Sylius\Component\Taxonomy\Model\TaxonInterface;

class FacetBlockRepository extends EntityRepository implements FacetBlockRepositoryInterface
{
    public function findByScope(?TaxonInterface $taxon): array
    {
        $queryBuilder = $this->createQueryBuilder('block')
            ->addOrderBy('block.position', 'ASC')
            ->addOrderBy('block.id', 'ASC')
        ;

        if (null === $taxon) {
            $queryBuilder->andWhere('block.taxon IS NULL');
        } else {
            $queryBuilder->andWhere('block.taxon = :taxon')->setParameter('taxon', $taxon);
        }

        /** @var array<int, FacetBlockInterface> $blocks */
        $blocks = $queryBuilder->getQuery()->getResult();

        return $blocks;
    }

    public function findForTaxon(?TaxonInterface $taxon): array
    {
        $scopes = [];
        if (null !== $taxon) {
            $scopes = [$taxon, ...$taxon->getAncestors()->toArray()];
        }
        $scopes[] = null;

        foreach ($scopes as $scope) {
            $blocks = $this->findByScope($scope);
            if ([] !== $blocks) {
                return array_values(array_filter($blocks, static fn (FacetBlockInterface $block): bool => $block->isEnabled()));
            }
        }

        return [];
    }
}
