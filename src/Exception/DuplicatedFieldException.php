<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Exception;

use AKAWAKA\SyliusOpenSearchPlugin\Document\Contributor\DocumentFieldContributorInterface;

final class DuplicatedFieldException extends \LogicException
{
    public static function forField(string $field, DocumentFieldContributorInterface $contributor): self
    {
        return new self(sprintf(
            'The field "%s" declared by "%s" is already declared by another document contributor: each field must have a single owner.',
            $field,
            $contributor::class,
        ));
    }
}
