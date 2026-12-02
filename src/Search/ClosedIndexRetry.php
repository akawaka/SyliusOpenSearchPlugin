<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Search;

use OpenSearch\Common\Exceptions\BadRequest400Exception;

/**
 * Applying synonyms to a live index closes it for a fraction of a second. Instead of failing,
 * a search that hits the closed index waits a little and tries again.
 * Any other error is reported immediately.
 */
final class ClosedIndexRetry
{
    public function __construct(
        private readonly int $attempts = 4,
        private readonly int $delayMilliseconds = 250,
    ) {
    }

    /**
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    public function call(callable $operation): mixed
    {
        for ($attempt = 1; ; ++$attempt) {
            try {
                return $operation();
            } catch (BadRequest400Exception $exception) {
                if ($attempt >= $this->attempts || !str_contains($exception->getMessage(), 'index_closed_exception')) {
                    throw $exception;
                }

                usleep($this->delayMilliseconds * 1000);
            }
        }
    }
}
