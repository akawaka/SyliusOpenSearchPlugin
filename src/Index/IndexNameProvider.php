<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Index;

use Symfony\Component\Clock\ClockInterface;

/**
 * One index per channel and locale, exposed through a stable alias.
 * The real indices are timestamped so a new one can be built next to the live one.
 */
final class IndexNameProvider
{
    public function __construct(
        private readonly string $prefix,
        private readonly ClockInterface $clock,
    ) {
    }

    public function getAlias(string $channelCode, string $localeCode): string
    {
        return $this->sanitize(sprintf('%s_%s_%s', $this->prefix, $channelCode, $localeCode));
    }

    public function createIndexName(string $alias): string
    {
        return sprintf('%s_%s', $alias, $this->clock->now()->format('YmdHisv'));
    }

    private function sanitize(string $name): string
    {
        return trim((string) preg_replace('/[^a-z0-9_]+/', '_', strtolower($name)), '_');
    }
}
