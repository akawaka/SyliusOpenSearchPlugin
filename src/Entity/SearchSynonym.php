<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Entity;

use AKAWAKA\SyliusOpenSearchPlugin\Repository\SearchSynonymRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: SearchSynonymRepository::class)]
#[ORM\Table(name: 'akawaka_search_synonym')]
#[Assert\Callback(callback: 'validate', groups: ['sylius'])]
class SearchSynonym implements SearchSynonymInterface
{
    /** One term: letters, digits, spaces, hyphens, apostrophes and dots. No operator of the synonym syntax. */
    private const TERM_PATTERN = '/^[\p{L}\p{N}][\p{L}\p{N} \'’.\-]*$/u';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    protected ?int $id = null;

    #[ORM\Column(type: 'string', length: 500)]
    #[Assert\NotBlank(groups: ['sylius'])]
    #[Assert\Length(max: 500, groups: ['sylius'])]
    protected ?string $terms = null;

    #[ORM\Column(type: 'string', length: 500, nullable: true)]
    #[Assert\Length(max: 500, groups: ['sylius'])]
    protected ?string $targets = null;

    #[ORM\Column(name: 'channel_code', type: 'string', length: 255, nullable: true)]
    protected ?string $channelCode = null;

    #[ORM\Column(name: 'locale_code', type: 'string', length: 16, nullable: true)]
    protected ?string $localeCode = null;

    #[ORM\Column(type: 'boolean')]
    protected bool $enabled = true;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTerms(): ?string
    {
        return $this->terms;
    }

    public function setTerms(?string $terms): void
    {
        $this->terms = $terms;
    }

    public function getTargets(): ?string
    {
        return $this->targets;
    }

    public function setTargets(?string $targets): void
    {
        $this->targets = '' === trim((string) $targets) ? null : $targets;
    }

    public function getChannelCode(): ?string
    {
        return $this->channelCode;
    }

    public function setChannelCode(?string $channelCode): void
    {
        $this->channelCode = '' === $channelCode ? null : $channelCode;
    }

    public function getLocaleCode(): ?string
    {
        return $this->localeCode;
    }

    public function setLocaleCode(?string $localeCode): void
    {
        $this->localeCode = '' === $localeCode ? null : $localeCode;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }

    public function getTermList(): array
    {
        return self::splitTerms($this->terms);
    }

    public function getTargetList(): array
    {
        return self::splitTerms($this->targets);
    }

    public function toRules(): array
    {
        $terms = $this->getTermList();
        $targets = $this->getTargetList();

        if ([] === $targets) {
            return count($terms) >= 2 ? [implode(', ', $terms)] : [];
        }

        $rules = [];
        foreach ($terms as $term) {
            $rules[] = sprintf('%s => %s', $term, implode(', ', array_values(array_unique([$term, ...$targets]))));
        }

        return $rules;
    }

    public function appliesTo(string $channelCode, string $localeCode): bool
    {
        return (null === $this->channelCode || $this->channelCode === $channelCode) &&
            (null === $this->localeCode || $this->localeCode === $localeCode);
    }

    public function validate(ExecutionContextInterface $context): void
    {
        $terms = self::splitTerms($this->terms);
        $targets = self::splitTerms($this->targets);

        foreach (['terms' => $terms, 'targets' => $targets] as $field => $list) {
            foreach ($list as $term) {
                if (1 !== preg_match(self::TERM_PATTERN, $term)) {
                    $context->buildViolation('akawaka_sylius_open_search.synonym.invalid_term')
                        ->setParameter('{{ term }}', $term)
                        ->atPath($field)
                        ->addViolation();

                    return;
                }
            }
        }

        if ([] === $targets && count($terms) < 2) {
            $context->buildViolation('akawaka_sylius_open_search.synonym.at_least_two_terms')
                ->atPath('terms')
                ->addViolation();
        }
    }

    /** @return array<int, string> */
    private static function splitTerms(?string $value): array
    {
        $terms = array_map(
            static fn (string $term): string => mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($term))),
            explode(',', (string) $value),
        );

        return array_values(array_unique(array_filter($terms, static fn (string $term): bool => '' !== $term)));
    }
}
