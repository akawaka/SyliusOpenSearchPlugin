<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Repository;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\SearchSynonymInterface;
use Sylius\Resource\Doctrine\Persistence\RepositoryInterface;

/** @extends RepositoryInterface<SearchSynonymInterface> */
interface SearchSynonymRepositoryInterface extends RepositoryInterface
{
    /** @return array<int, SearchSynonymInterface> */
    public function findEnabled(): array;
}
