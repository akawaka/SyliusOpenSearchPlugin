<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search;

use AKAWAKA\SyliusOpenSearchPlugin\Exception\SearchUnavailableException;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexNameProvider;
use OpenSearch\Client;
use OpenSearch\Common\Exceptions\OpenSearchException;

class ProductSuggester
{
    public function __construct(
        private readonly Client $client,
        private readonly IndexNameProvider $indexNameProvider,
        private readonly SuggestQueryBuilder $queryBuilder,
        private readonly ClosedIndexRetry $retry = new ClosedIndexRetry(),
    ) {
    }

    /** @throws SearchUnavailableException */
    public function suggest(string $channelCode, string $localeCode, string $query): SuggestResult
    {
        $query = trim($query);
        if ('' === $query) {
            return new SuggestResult([], []);
        }

        try {
            /** @var array{hits: array{hits: array<int, array{_id: string}>}, suggest?: array{terms?: array<int, array{options: array<int, array{text: string}>}>}} $response */
            $response = $this->retry->call(fn (): array => $this->client->search([
                'index' => $this->indexNameProvider->getAlias($channelCode, $localeCode),
                'body' => $this->queryBuilder->build($query),
            ]));
        } catch (OpenSearchException $exception) {
            throw SearchUnavailableException::fromPrevious($exception);
        }

        return new SuggestResult(
            array_map(static fn (array $hit): int => (int) $hit['_id'], $response['hits']['hits']),
            $this->extractTerms($response['suggest']['terms'][0]['options'] ?? [], $query),
        );
    }

    /**
     * @param array<int, array{text: string}> $options
     *
     * @return array<int, string>
     */
    private function extractTerms(array $options, string $query): array
    {
        $terms = [];
        foreach ($options as $option) {
            $key = mb_strtolower($option['text']);
            // The completed term must bring something: skip what was typed as is.
            if ($key !== mb_strtolower($query)) {
                $terms[$key] ??= $option['text'];
            }
        }

        return array_values($terms);
    }
}
