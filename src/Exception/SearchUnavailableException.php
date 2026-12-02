<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Exception;

final class SearchUnavailableException extends \RuntimeException
{
    public static function fromPrevious(\Throwable $previous): self
    {
        return new self('The search engine is currently unavailable.', 0, $previous);
    }
}
