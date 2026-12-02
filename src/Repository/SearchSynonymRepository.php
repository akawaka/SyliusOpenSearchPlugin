<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Repository;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\SearchSynonymInterface;
use Sylius\Bundle\ResourceBundle\Doctrine\ORM\EntityRepository;

class SearchSynonymRepository extends EntityRepository implements SearchSynonymRepositoryInterface
{
    public function findEnabled(): array
    {
        /** @var array<int, SearchSynonymInterface> $synonyms */
        $synonyms = $this->createQueryBuilder('synonym')
            ->andWhere('synonym.enabled = true')
            ->orderBy('synonym.id', 'ASC')
            ->getQuery()
            ->getResult()
        ;

        return $synonyms;
    }
}
