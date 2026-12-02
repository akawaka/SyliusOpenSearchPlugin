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

    /** Creates a new timestamped index for the alias and returns its name. */
    public function createIndex(string $alias, string $localeCode): string
    {
        $index = $this->indexNameProvider->createIndexName($alias);

        $this->client->indices()->create([
            'index' => $index,
            'body' => $this->definitionProvider->getDefinition($localeCode),
        ]);

        return $index;
    }

    /**
     * @param iterable<string, array<string, mixed>> $documents documents indexed by their id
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
