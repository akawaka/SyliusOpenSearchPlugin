<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Entity;

use AKAWAKA\SyliusOpenSearchPlugin\Repository\FacetBlockRepository;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetDefinition;
use Doctrine\ORM\Mapping as ORM;
use Sylius\Component\Taxonomy\Model\TaxonInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: FacetBlockRepository::class)]
#[ORM\Table(name: 'akawaka_search_facet_block')]
#[Assert\Callback(callback: 'validate', groups: ['sylius'])]
class FacetBlock implements FacetBlockInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    protected ?int $id = null;

    #[ORM\Column(type: 'string', length: 32)]
    #[Assert\NotBlank(groups: ['sylius'])]
    #[Assert\Choice(choices: FacetDefinition::TYPES, groups: ['sylius'])]
    protected ?string $type = null;

    #[ORM\Column(type: 'integer')]
    protected int $position = 0;

    #[ORM\Column(type: 'boolean')]
    protected bool $enabled = true;

    #[ORM\ManyToOne(targetEntity: TaxonInterface::class)]
    #[ORM\JoinColumn(name: 'taxon_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    protected ?TaxonInterface $taxon = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    #[Assert\Length(max: 255, groups: ['sylius'])]
    protected ?string $title = null;

    #[ORM\Column(name: 'option_code', type: 'string', length: 255, nullable: true)]
    protected ?string $optionCode = null;

    #[ORM\Column(name: 'attribute_code', type: 'string', length: 255, nullable: true)]
    protected ?string $attributeCode = null;

    #[ORM\Column(type: 'string', length: 16)]
    protected string $mode = self::MODE_AUTO;

    #[ORM\Column(name: 'value_limit', type: 'integer')]
    #[Assert\Range(min: 1, max: 100, groups: ['sylius'])]
    protected int $limit = 20;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(?string $type): void
    {
        $this->type = $type;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): void
    {
        $this->position = $position;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }

    public function getTaxon(): ?TaxonInterface
    {
        return $this->taxon;
    }

    public function setTaxon(?TaxonInterface $taxon): void
    {
        $this->taxon = $taxon;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): void
    {
        $this->title = '' === trim((string) $title) ? null : trim((string) $title);
    }

    public function getOptionCode(): ?string
    {
        return $this->optionCode;
    }

    public function setOptionCode(?string $optionCode): void
    {
        $this->optionCode = '' === $optionCode ? null : $optionCode;
    }

    public function getAttributeCode(): ?string
    {
        return $this->attributeCode;
    }

    public function setAttributeCode(?string $attributeCode): void
    {
        $this->attributeCode = '' === $attributeCode ? null : $attributeCode;
    }

    public function getMode(): string
    {
        return $this->mode;
    }

    public function setMode(string $mode): void
    {
        $this->mode = in_array($mode, self::MODES, true) ? $mode : self::MODE_AUTO;
    }

    public function getLimit(): int
    {
        return $this->limit;
    }

    public function setLimit(int $limit): void
    {
        $this->limit = $limit;
    }

    public function validate(ExecutionContextInterface $context): void
    {
        if (FacetDefinition::TYPE_OPTION === $this->type && null === $this->optionCode) {
            $context->buildViolation('akawaka_sylius_open_search.facet.option_required')->atPath('optionCode')->addViolation();
        }

        if (FacetDefinition::TYPE_ATTRIBUTE === $this->type && null === $this->attributeCode) {
            $context->buildViolation('akawaka_sylius_open_search.facet.attribute_required')->atPath('attributeCode')->addViolation();
        }
    }
}
