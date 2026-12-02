<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Status;

use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexDefinitionProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexManager;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexNameProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexTargetProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Synonym\SynonymProvider;

/** What the administration shows about the indices: do they exist, how many documents, are the synonyms applied. */
class IndexStatusProvider
{
    public function __construct(
        private readonly IndexTargetProvider $targetProvider,
        private readonly IndexNameProvider $indexNameProvider,
        private readonly IndexManager $indexManager,
        private readonly SynonymProvider $synonymProvider,
    ) {
    }

    public function isReachable(): bool
    {
        return $this->indexManager->isReachable();
    }

    /** @return array<int, IndexStatus> */
    public function getStatuses(): array
    {
        $statuses = [];

        foreach ($this->targetProvider->getTargets() as [$channelCode, $localeCode]) {
            $alias = $this->indexNameProvider->getAlias($channelCode, $localeCode);
            $indices = $this->indexManager->getIndicesBehindAlias($alias);

            $documents = null;
            $synonyms = null;
            if ([] !== $indices) {
                $documents = $this->indexManager->countDocuments($alias);
                $expected = IndexDefinitionProvider::hashSynonyms($this->synonymProvider->getRules($channelCode, $localeCode));
                $synonyms = $this->indexManager->getSynonymsHash($indices[0]) === $expected
                    ? IndexStatus::SYNONYMS_UP_TO_DATE
                    : IndexStatus::SYNONYMS_OUTDATED;
            }

            $statuses[] = new IndexStatus($alias, $channelCode, $localeCode, $indices, $documents, $synonyms);
        }

        return $statuses;
    }
}
