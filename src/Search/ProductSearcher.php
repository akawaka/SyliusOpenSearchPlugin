<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search;

use AKAWAKA\SyliusOpenSearchPlugin\Exception\SearchUnavailableException;
use AKAWAKA\SyliusOpenSearchPlugin\Index\IndexNameProvider;
use OpenSearch\Client;
use OpenSearch\Common\Exceptions\OpenSearchException;

class ProductSearcher
{
    public function __construct(
        private readonly Client $client,
        private readonly IndexNameProvider $indexNameProvider,
        private readonly SearchQueryBuilder $queryBuilder,
        private readonly ClosedIndexRetry $retry = new ClosedIndexRetry(),
    ) {
    }

    /** @throws SearchUnavailableException when OpenSearch cannot answer (down, index missing, ...) */
    public function search(SearchCriteria $criteria): SearchResult
    {
        try {
            /** @var array{hits: array{total: array{value: int}, hits: array<int, array{_id: string}>}, aggregations?: array{taxons?: array{buckets: array<int, array{key: string, doc_count: int}>}}} $response */
            $response = $this->retry->call(fn (): array => $this->client->search([
                'index' => $this->indexNameProvider->getAlias($criteria->channelCode, $criteria->localeCode),
                'body' => $this->queryBuilder->build($criteria),
            ]));
        } catch (OpenSearchException $exception) {
            throw SearchUnavailableException::fromPrevious($exception);
        }

        $facets = [];
        foreach ($response['aggregations']['taxons']['buckets'] ?? [] as $bucket) {
            $facets[(string) $bucket['key']] = $bucket['doc_count'];
        }

        return new SearchResult(
            array_map(static fn (array $hit): int => (int) $hit['_id'], $response['hits']['hits']),
            $response['hits']['total']['value'],
            $criteria->page,
            $criteria->perPage,
            $facets,
        );
    }
}
