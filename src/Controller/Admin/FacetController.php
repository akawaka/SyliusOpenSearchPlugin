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
        $code = (string) $request->query->get('taxon', '');
        $taxon = '' === $code ? null : $this->taxonRepository->findOneBy(['code' => $code]);
        if ('' !== $code && null === $taxon) {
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

            return new RedirectResponse($this->urlGenerator->generate('akawaka_sylius_open_search_admin_facets', null === $taxon ? [] : ['taxon' => $taxon->getCode()]));
        }

        return new Response($this->twig->render('@AKAWAKASyliusOpenSearchPlugin/admin/facet/index.html.twig', [
            'form' => $form->createView(),
            'taxon' => $taxon,
            'taxons' => $this->getTaxonChoices(),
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

        foreach (array_values($submitted) as $position => $block) {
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

    /** @return array<string, string> */
    private function getTaxonChoices(): array
    {
        $choices = [];
        foreach ($this->taxonRepository->findBy([], ['left' => 'ASC']) as $taxon) {
            $choices[sprintf('%s%s (%s)', str_repeat('— ', max(0, $taxon->getLevel())), (string) $taxon->getName(), (string) $taxon->getCode())] = (string) $taxon->getCode();
        }

        return $choices;
    }

    private function addFlash(Request $request, string $type, string $message): void
    {
        $session = $request->hasSession() ? $request->getSession() : null;
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($type, $this->translator->trans($message, [], 'messages'));
        }
    }
}
