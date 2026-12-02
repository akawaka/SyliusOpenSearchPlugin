<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Exception;

final class IndexingFailedException extends \RuntimeException
{
    /** @param array<int, string> $errors */
    public static function fromBulkErrors(string $index, array $errors): self
    {
        return new self(sprintf(
            'Bulk indexing into "%s" failed for %d document(s). First errors: %s',
            $index,
            count($errors),
            implode(' | ', array_slice($errors, 0, 3)),
        ));
    }
}
