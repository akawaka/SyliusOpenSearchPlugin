<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Index;

use AKAWAKA\SyliusOpenSearchPlugin\Exception\IndexingFailedException;
use OpenSearch\Client;
use OpenSearch\Common\Exceptions\Missing404Exception;

class IndexManager
{
    public function __construct(
        private readonly Client $client,
        private readonly IndexNameProvider $indexNameProvider,
        private readonly IndexDefinitionProvider $definitionProvider,
    ) {
    }

    /**
     * Creates a new timestamped index for the alias and returns its name.
     *
     * @param array<int, string> $synonymRules
     */
    public function createIndex(string $alias, string $localeCode, array $synonymRules = []): string
    {
        $index = $this->indexNameProvider->createIndexName($alias);

        $this->client->indices()->create([
            'index' => $index,
            'body' => $this->definitionProvider->getDefinition($localeCode, $synonymRules),
        ]);

        return $index;
    }

    /**
     * @param iterable<int|string, array<string, mixed>> $documents documents indexed by their id
     *
     * @return int number of indexed documents
     */
    public function bulkIndex(string $index, iterable $documents): int
    {
        $body = [];
        $count = 0;

        foreach ($documents as $id => $document) {
            $body[] = ['index' => ['_index' => $index, '_id' => (string) $id]];
            $body[] = $document;
            ++$count;
        }

        if ([] === $body) {
            return 0;
        }

        /** @var array{errors?: bool, items?: array<int, array<string, array{error?: mixed, _id?: string}>>} $response */
        $response = $this->client->bulk(['body' => $body]);

        if (true === ($response['errors'] ?? false)) {
            $errors = [];
            foreach ($response['items'] ?? [] as $item) {
                $result = reset($item);
                if (false !== $result && isset($result['error'])) {
                    $errors[] = sprintf('[%s] %s', $result['_id'] ?? '?', json_encode($result['error'], \JSON_UNESCAPED_UNICODE));
                }
            }

            throw IndexingFailedException::fromBulkErrors($index, $errors);
        }

        return $count;
    }

    /**
     * Removes documents. A document that is already gone is not an error.
     *
     * @param array<int, string> $ids
     */
    public function bulkDelete(string $index, array $ids): void
    {
        if ([] === $ids) {
            return;
        }

        $body = [];
        foreach ($ids as $id) {
            $body[] = ['delete' => ['_index' => $index, '_id' => $id]];
        }

        /** @var array{items?: array<int, array<string, array{status?: int, error?: mixed, _id?: string}>>} $response */
        $response = $this->client->bulk(['body' => $body]);

        $errors = [];
        foreach ($response['items'] ?? [] as $item) {
            $result = reset($item);
            if (false !== $result && isset($result['error']) && 404 !== ($result['status'] ?? null)) {
                $errors[] = sprintf('[%s] %s', $result['_id'] ?? '?', json_encode($result['error'], \JSON_UNESCAPED_UNICODE));
            }
        }

        if ([] !== $errors) {
            throw IndexingFailedException::fromBulkErrors($index, $errors);
        }
    }

    public function isReachable(): bool
    {
        try {
            return $this->client->ping();
        } catch (\Throwable) {
            return false;
        }
    }

    public function countDocuments(string $indexOrAlias): int
    {
        /** @var array{count?: int} $response */
        $response = $this->client->count(['index' => $indexOrAlias]);

        return (int) ($response['count'] ?? 0);
    }

    public function refresh(string $index): void
    {
        $this->client->indices()->refresh(['index' => $index]);
    }

    /**
     * Atomically points the alias to the new index and removes the indices it used to target.
     *
     * @return array<int, string> removed indices
     */
    public function switchAlias(string $alias, string $newIndex): array
    {
        $previous = array_values(array_filter(
            $this->getIndicesBehindAlias($alias),
            static fn (string $index): bool => $index !== $newIndex,
        ));

        $actions = [['add' => ['index' => $newIndex, 'alias' => $alias]]];
        foreach ($previous as $index) {
            $actions[] = ['remove_index' => ['index' => $index]];
        }

        $this->client->indices()->updateAliases(['body' => ['actions' => $actions]]);

        return $previous;
    }

    /**
     * Applies new synonym rules to an existing index, without reindexing any document.
     *
     * OpenSearch only lets an analysis setting change while the index is closed: the index
     * does not answer for a very short moment (the time of the close/open round trip).
     *
     * @param array<int, string> $synonymRules
     */
    public function updateSynonyms(string $index, array $synonymRules): void
    {
        $indices = $this->client->indices();
        $filter = $this->definitionProvider->getSynonymFilter($synonymRules);

        $indices->close(['index' => $index]);

        try {
            $indices->putSettings(['index' => $index, 'body' => ['analysis' => ['filter' => ['search_synonyms' => $filter]]]]);
        } finally {
            // Whatever happens, the index must not stay closed.
            $indices->open(['index' => $index]);
            $this->client->cluster()->health(['index' => $index, 'wait_for_status' => 'yellow', 'timeout' => '30s']);
        }

        $indices->putMapping(['index' => $index, 'body' => ['_meta' => ['akawaka' => ['synonyms_hash' => IndexDefinitionProvider::hashSynonyms($synonymRules)]]]]);
    }

    /** Fingerprint of the synonym rules the index currently uses (null if unknown). */
    public function getSynonymsHash(string $index): ?string
    {
        /** @var array<string, array{mappings?: array{_meta?: array{akawaka?: array{synonyms_hash?: string}}}}> $mapping */
        $mapping = $this->client->indices()->getMapping(['index' => $index]);

        return $mapping[$index]['mappings']['_meta']['akawaka']['synonyms_hash'] ?? null;
    }

    public function deleteIndex(string $index): void
    {
        $this->client->indices()->delete(['index' => $index, 'ignore_unavailable' => true]);
    }

    /** @return array<int, string> */
    public function getIndicesBehindAlias(string $alias): array
    {
        try {
            /** @var array<string, mixed> $response */
            $response = $this->client->indices()->getAlias(['name' => $alias]);
        } catch (Missing404Exception) {
            return [];
        }

        return array_map('strval', array_keys($response));
    }
}
