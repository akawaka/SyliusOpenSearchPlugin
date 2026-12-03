<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Controller\Admin;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlockInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Form\Type\FacetBlocksType;
use AKAWAKA\SyliusOpenSearchPlugin\Repository\FacetBlockRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use Sylius\Component\Taxonomy\Model\TaxonInterface;
use Sylius\Component\Taxonomy\Repository\TaxonRepositoryInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/** Lists, adds, removes and reorders the facet blocks of the default configuration or of one taxon. */
final class FacetController
{
    /** @param TaxonRepositoryInterface<TaxonInterface> $taxonRepository */
    public function __construct(
        private readonly FacetBlockRepositoryInterface $blockRepository,
        private readonly TaxonRepositoryInterface $taxonRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly FormFactoryInterface $formFactory,
        private readonly Environment $twig,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $id = $request->query->getInt('taxon');
        $taxon = 0 === $id ? null : $this->taxonRepository->find($id);
        if (0 !== $id && null === $taxon) {
            return new RedirectResponse($this->urlGenerator->generate('akawaka_sylius_open_search_admin_facets'));
        }

        $blocks = $this->blockRepository->findByScope($taxon);
        $form = $this->formFactory->create(FacetBlocksType::class, ['blocks' => $blocks]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{blocks: array<int, FacetBlockInterface>} $data */
            $data = $form->getData();
            $this->save($blocks, $data['blocks'], $taxon);
            $this->addFlash($request, 'success', 'akawaka_sylius_open_search.admin.facets.saved');

            return new RedirectResponse($this->urlGenerator->generate('akawaka_sylius_open_search_admin_facets', null === $taxon ? [] : ['taxon' => $taxon->getId()]));
        }

        return new Response($this->twig->render('@AKAWAKASyliusOpenSearchPlugin/admin/facet/index.html.twig', [
            'form' => $form->createView(),
            'taxon' => $taxon,
            'configured_ids' => $this->getConfiguredTaxonIds(),
            'inherited_from' => null === $taxon || [] !== $blocks ? null : $this->findInheritedScope($taxon),
        ]));
    }

    /**
     * @param array<int, FacetBlockInterface> $previous
     * @param array<int, FacetBlockInterface> $submitted
     */
    private function save(array $previous, array $submitted, ?TaxonInterface $taxon): void
    {
        foreach ($previous as $block) {
            if (!in_array($block, $submitted, true)) {
                $this->entityManager->remove($block);
            }
        }

        // The form keeps its children in the order they were loaded: the order chosen by the user is the submitted position.
        $ordered = array_values($submitted);
        usort($ordered, static fn (FacetBlockInterface $a, FacetBlockInterface $b): int => $a->getPosition() <=> $b->getPosition());

        foreach ($ordered as $position => $block) {
            $block->setTaxon($taxon);
            $block->setPosition($position);
            $this->entityManager->persist($block);
        }

        $this->entityManager->flush();
    }

    /** The closest ancestor (or the default configuration, as null) whose blocks apply when a taxon has none. */
    private function findInheritedScope(TaxonInterface $taxon): ?TaxonInterface
    {
        foreach ($taxon->getAncestors() as $ancestor) {
            if ([] !== $this->blockRepository->findByScope($ancestor)) {
                return $ancestor;
            }
        }

        return null;
    }

    /** @return array<int, int> ids of the taxons that have blocks of their own */
    private function getConfiguredTaxonIds(): array
    {
        $ids = [];
        foreach ($this->blockRepository->findAll() as $block) {
            $id = $block->getTaxon()?->getId();
            if (null !== $id) {
                $ids[$id] = (int) $id;
            }
        }

        return array_values($ids);
    }

    private function addFlash(Request $request, string $type, string $message): void
    {
        $session = $request->hasSession() ? $request->getSession() : null;
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($type, $this->translator->trans($message, [], 'messages'));
        }
    }
}
