<?php

declare(strict_types=1);

namespace Tests\AKAWAKA\SyliusOpenSearchPlugin\Unit\Controller;

use AKAWAKA\SyliusOpenSearchPlugin\Controller\Admin\FacetController;
use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlock;
use AKAWAKA\SyliusOpenSearchPlugin\Repository\FacetBlockRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Taxonomy\Repository\TaxonRepositoryInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

final class FacetControllerTest extends TestCase
{
    public function test_the_order_chosen_by_the_user_is_saved(): void
    {
        $first = new FacetBlock();
        $first->setPosition(0);
        $second = new FacetBlock();
        $second->setPosition(1);
        $third = new FacetBlock();
        $third->setPosition(2);

        // The form keeps its children in the loaded order, but the user moved the third block to the top.
        $third->setPosition(0);
        $first->setPosition(1);
        $second->setPosition(2);

        $this->controller([$first, $second, $third], [$first, $second, $third])(new Request());

        self::assertSame(0, $third->getPosition());
        self::assertSame(1, $first->getPosition());
        self::assertSame(2, $second->getPosition());
    }

    /**
     * @param array<int, FacetBlock> $loaded
     * @param array<int, FacetBlock> $submitted
     */
    private function controller(array $loaded, array $submitted): FacetController
    {
        $repository = $this->createMock(FacetBlockRepositoryInterface::class);
        $repository->method('findByScope')->willReturn($loaded);

        $form = $this->createMock(FormInterface::class);
        $form->method('isSubmitted')->willReturn(true);
        $form->method('isValid')->willReturn(true);
        $form->method('getData')->willReturn(['blocks' => $submitted]);

        $formFactory = $this->createMock(FormFactoryInterface::class);
        $formFactory->method('create')->willReturn($form);

        $router = $this->createMock(UrlGeneratorInterface::class);
        $router->method('generate')->willReturn('/admin/facets');

        return new FacetController(
            $repository,
            $this->createMock(TaxonRepositoryInterface::class),
            $this->createMock(EntityManagerInterface::class),
            $formFactory,
            $this->createMock(Environment::class),
            $router,
            $this->createMock(TranslatorInterface::class),
        );
    }
}
