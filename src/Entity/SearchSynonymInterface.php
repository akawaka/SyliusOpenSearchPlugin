<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Entity;

use Sylius\Resource\Model\ResourceInterface;

interface SearchSynonymInterface extends ResourceInterface
{
    /** Comma separated terms, e.g. "sweater, pullover, jumper". */
    public function getTerms(): ?string;

    public function setTerms(?string $terms): void;

    /** Comma separated terms to also search for, e.g. "t-shirt, tee". Empty: the terms are interchangeable. */
    public function getTargets(): ?string;

    public function setTargets(?string $targets): void;

    public function getChannelCode(): ?string;

    public function setChannelCode(?string $channelCode): void;

    public function getLocaleCode(): ?string;

    public function setLocaleCode(?string $localeCode): void;

    public function isEnabled(): bool;

    public function setEnabled(bool $enabled): void;

    /** @return array<int, string> */
    public function getTermList(): array;

    /** @return array<int, string> */
    public function getTargetList(): array;

    /**
     * Rules in the OpenSearch synonym syntax.
     *
     * Without targets, the terms are interchangeable: "a, b, c".
     * With targets, each term also searches the targets: "a => a, t1, t2".
     *
     * @return array<int, string>
     */
    public function toRules(): array;

    /** Whether the synonym applies to the index of the given channel and locale. */
    public function appliesTo(string $channelCode, string $localeCode): bool;
}
