<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Entity;

use Sylius\Component\Taxonomy\Model\TaxonInterface;
use Sylius\Resource\Model\ResourceInterface;

/** A block of the facet sidebar: global (no taxon) or specific to a taxon and its sub-taxons. */
interface FacetBlockInterface extends ResourceInterface
{
    public const MODE_AUTO = 'auto';

    public const MODE_CHILDREN = 'children';

    public const MODE_PARENT = 'parent';

    public const MODES = [self::MODE_AUTO, self::MODE_CHILDREN, self::MODE_PARENT];

    public function getType(): ?string;

    public function setType(?string $type): void;

    public function getPosition(): int;

    public function setPosition(int $position): void;

    public function isEnabled(): bool;

    public function setEnabled(bool $enabled): void;

    public function getTaxon(): ?TaxonInterface;

    public function setTaxon(?TaxonInterface $taxon): void;

    public function getTitle(): ?string;

    public function setTitle(?string $title): void;

    public function getOptionCode(): ?string;

    public function setOptionCode(?string $optionCode): void;

    public function getAttributeCode(): ?string;

    public function setAttributeCode(?string $attributeCode): void;

    /** Taxon list: show the children of the current taxon, its siblings, or whichever exists. */
    public function getMode(): string;

    public function setMode(string $mode): void;

    /** Maximum number of values listed. */
    public function getLimit(): int;

    public function setLimit(int $limit): void;
}
