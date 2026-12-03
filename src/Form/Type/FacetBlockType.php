<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Form\Type;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlock;
use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlockInterface;
use AKAWAKA\SyliusOpenSearchPlugin\Search\Facet\FacetTypeRegistry;
use Sylius\Component\Product\Model\ProductAttributeInterface;
use Sylius\Component\Product\Model\ProductOptionInterface;
use Sylius\Resource\Doctrine\Persistence\RepositoryInterface;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** One block of the facet sidebar. The fields that do not apply to the chosen type are hidden by the page. */
final class FacetBlockType extends AbstractType
{
    /**
     * @param RepositoryInterface<ProductOptionInterface>    $optionRepository
     * @param RepositoryInterface<ProductAttributeInterface> $attributeRepository
     */
    public function __construct(
        private readonly RepositoryInterface $optionRepository,
        private readonly RepositoryInterface $attributeRepository,
        private readonly FacetTypeRegistry $facetTypes,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $withLimit = $this->facetTypes->getTypesWithLimit();

        $modes = [];
        foreach (FacetBlockInterface::MODES as $mode) {
            $modes['akawaka_sylius_open_search.facet.mode.' . $mode] = $mode;
        }

        $builder
            ->add('type', ChoiceType::class, [
                'label' => 'akawaka_sylius_open_search.form.facet.type',
                'choices' => $this->facetTypes->getChoices(),
                'choice_translation_domain' => 'messages',
                // Lets the page show the "maximum values" setting only for the types that use it.
                'choice_attr' => static fn (string $type): array => in_array($type, $withLimit, true) ? ['data-limit' => ''] : [],
            ])
            ->add('title', TextType::class, [
                'label' => 'akawaka_sylius_open_search.form.facet.title',
                'help' => 'akawaka_sylius_open_search.form.facet.title_help',
                'required' => false,
            ])
            ->add('mode', ChoiceType::class, [
                'label' => 'akawaka_sylius_open_search.form.facet.mode',
                'choices' => $modes,
                'choice_translation_domain' => 'messages',
            ])
            ->add('optionCode', ChoiceType::class, [
                'label' => 'akawaka_sylius_open_search.form.facet.option',
                'choices' => $this->getOptionChoices(),
                'placeholder' => '',
                'required' => false,
            ])
            ->add('attributeCode', ChoiceType::class, [
                'label' => 'akawaka_sylius_open_search.form.facet.attribute',
                'choices' => $this->getAttributeChoices(),
                'placeholder' => '',
                'required' => false,
            ])
            ->add('limit', IntegerType::class, [
                'label' => 'akawaka_sylius_open_search.form.facet.limit',
                'help' => 'akawaka_sylius_open_search.form.facet.limit_help',
            ])
            ->add('enabled', CheckboxType::class, [
                'label' => 'akawaka_sylius_open_search.form.facet.enabled',
                'required' => false,
            ])
            ->add('position', IntegerType::class, ['required' => false, 'empty_data' => '0'])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => FacetBlock::class,
            'validation_groups' => ['sylius'],
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'akawaka_sylius_open_search_facet_block';
    }

    /** @return array<string, string> */
    private function getOptionChoices(): array
    {
        $choices = [];
        foreach ($this->optionRepository->findAll() as $option) {
            $choices[sprintf('%s (%s)', (string) $option->getName(), (string) $option->getCode())] = (string) $option->getCode();
        }

        return $choices;
    }

    /** @return array<string, string> */
    private function getAttributeChoices(): array
    {
        $choices = [];
        foreach ($this->attributeRepository->findAll() as $attribute) {
            $choices[sprintf('%s (%s)', (string) $attribute->getName(), (string) $attribute->getCode())] = (string) $attribute->getCode();
        }

        return $choices;
    }
}
