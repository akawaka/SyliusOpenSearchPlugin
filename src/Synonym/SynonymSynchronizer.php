<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Synonym;

use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexDefinitionProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexManager;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexNameProvider;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexTargetProvider;

/**
 * Makes the indices use the synonyms currently defined in the administration.
 * An index whose rules did not change is left alone, so it is cheap to call often.
 */
class SynonymSynchronizer
{
    public function __construct(
        private readonly IndexTargetProvider $targetProvider,
        private readonly IndexNameProvider $indexNameProvider,
        private readonly IndexManager $indexManager,
        private readonly SynonymProvider $synonymProvider,
    ) {
    }

    /** @return array<int, SynonymSyncResult> */
    public function sync(?string $channelCode = null, ?string $localeCode = null, bool $force = false): array
    {
        $results = [];

        foreach ($this->targetProvider->getTargets($channelCode, $localeCode) as [$channel, $locale]) {
            $alias = $this->indexNameProvider->getAlias($channel, $locale);
            $rules = $this->synonymProvider->getRules($channel, $locale);
            $indices = $this->indexManager->getIndicesBehindAlias($alias);

            if ([] === $indices) {
                $results[] = new SynonymSyncResult($alias, SynonymSyncResult::MISSING, count($rules));

                continue;
            }

            $hash = IndexDefinitionProvider::hashSynonyms($rules);
            $updated = [];
            foreach ($indices as $index) {
                if ($force || $this->indexManager->getSynonymsHash($index) !== $hash) {
                    $this->indexManager->updateSynonyms($index, $rules);
                    $updated[] = $index;
                }
            }

            $results[] = new SynonymSyncResult(
                $alias,
                [] === $updated ? SynonymSyncResult::UNCHANGED : SynonymSyncResult::UPDATED,
                count($rules),
                $updated,
            );
        }

        return $results;
    }
}
