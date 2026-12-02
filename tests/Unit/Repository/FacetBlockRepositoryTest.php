<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Repository;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlock;
use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlockInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Repository\FacetBlockRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Model\Taxon;
use Sylius\Component\Taxonomy\Model\TaxonInterface;

final class FacetBlockRepositoryTest extends TestCase
{
    public function test_the_closest_scope_with_blocks_wins_and_only_enabled_blocks_are_displayed(): void
    {
        $root = new Taxon();
        $kitchen = $this->taxon('KITCHEN', $root);
        $mugs = $this->taxon('MUGS', $kitchen);

        $default = $this->block(true);
        $kitchenDisabled = $this->block(false);
        $kitchenEnabled = $this->block(true);

        $repository = $this->repository([
            'MUGS' => [],
            'KITCHEN' => [$kitchenDisabled, $kitchenEnabled],
            'ROOT' => [],
            '' => [$default],
        ]);

        self::assertSame([$kitchenEnabled], $repository->findForTaxon($mugs));
        self::assertSame([$kitchenEnabled], $repository->findForTaxon($kitchen));
        self::assertSame([$default], $repository->findForTaxon(null));
    }

    public function test_a_scope_whose_blocks_are_all_disabled_shows_no_block(): void
    {
        $mugs = $this->taxon('MUGS', null);

        $repository = $this->repository(['MUGS' => [$this->block(false)], '' => [$this->block(true)]]);

        self::assertSame([], $repository->findForTaxon($mugs));
    }

    private function block(bool $enabled): FacetBlockInterface
    {
        $block = new FacetBlock();
        $block->setEnabled($enabled);

        return $block;
    }

    private function taxon(string $code, ?TaxonInterface $parent): TaxonInterface
    {
        $taxon = new Taxon();
        $taxon->setCode($code);
        $taxon->setParent($parent);

        return $taxon;
    }

    /** @param array<string, array<int, FacetBlockInterface>> $blocksByScope */
    private function repository(array $blocksByScope): FacetBlockRepository
    {
        return new class($this->createMock(EntityManagerInterface::class), new ClassMetadata(FacetBlock::class), $blocksByScope) extends FacetBlockRepository {
            /** @param array<string, array<int, FacetBlockInterface>> $blocksByScope */
            public function __construct(EntityManagerInterface $em, ClassMetadata $class, private readonly array $blocksByScope)
            {
                parent::__construct($em, $class);
            }

            public function findByScope(?TaxonInterface $taxon): array
            {
                return $this->blocksByScope[$taxon?->getCode() ?? ''] ?? [];
            }
        };
    }
}
