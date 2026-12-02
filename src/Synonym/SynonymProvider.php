<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Synonym;

use AKAWAKA\SyliusOpenSearchPlugin\Repository\SearchSynonymRepositoryInterface;

class SynonymProvider
{
    public function __construct(private readonly SearchSynonymRepositoryInterface $repository)
    {
    }

    /**
     * Synonym rules (OpenSearch syntax) of the index of a channel and locale, sorted and
     * deduplicated so that the same rules always produce the same hash.
     *
     * @return array<int, string>
     */
    public function getRules(string $channelCode, string $localeCode): array
    {
        $rules = [];
        foreach ($this->repository->findEnabled() as $synonym) {
            if ($synonym->appliesTo($channelCode, $localeCode)) {
                foreach ($synonym->toRules() as $rule) {
                    $rules[$rule] = $rule;
                }
            }
        }

        $rules = array_values($rules);
        sort($rules);

        return $rules;
    }
}
