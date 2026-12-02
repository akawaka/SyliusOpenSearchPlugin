<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor;

use AKAWAKA\SyliusOpenSearchPlugin\Document\Attribute\AsDocumentFieldContributor;
use AKAWAKA\SyliusOpenSearchPlugin\Document\DocumentContext;
use AKAWAKA\SyliusOpenSearchPlugin\Index\Mapping;

#[AsDocumentFieldContributor(searchBoost: ['name' => 5.0])]
final class NameContributor implements DocumentFieldContributorInterface
{
    public function getMapping(): array
    {
        return [
            'name' => Mapping::text() + [
                'fields' => [
                    'autocomplete' => ['type' => 'text', 'analyzer' => 'autocomplete_index', 'search_analyzer' => 'autocomplete_search'],
                    'raw' => ['type' => 'keyword', 'normalizer' => 'lowercase_normalizer'],
                ],
            ],
            'suggest' => ['type' => 'completion', 'analyzer' => 'suggest_analyzer', 'search_analyzer' => 'suggest_analyzer'],
        ];
    }

    public function contribute(DocumentContext $context, array $document): array
    {
        $name = (string) $context->translation->getName();

        return [
            ...$document,
            'name' => $name,
            'suggest' => ['input' => $this->getSuggestInputs($name)],
        ];
    }

    /**
     * "red cotton shirt" => ["red cotton shirt", "cotton shirt", "shirt"], so that a
     * prefix of any word of the name can be completed.
     *
     * @return array<int, string>
     */
    private function getSuggestInputs(string $name): array
    {
        $words = preg_split('/\s+/u', trim($name), -1, \PREG_SPLIT_NO_EMPTY);
        if (false === $words) {
            return [];
        }

        $inputs = [];
        for ($i = 0, $count = count($words); $i < $count; ++$i) {
            $inputs[] = implode(' ', array_slice($words, $i));
        }

        return $inputs;
    }
}
