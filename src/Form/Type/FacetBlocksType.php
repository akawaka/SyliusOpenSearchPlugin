<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Form\Type;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\FacetBlock;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** The blocks of one scope (the default ones, or the ones of a taxon), added, removed and ordered together. */
final class FacetBlocksType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('blocks', CollectionType::class, [
            'entry_type' => FacetBlockType::class,
            'allow_add' => true,
            'allow_delete' => true,
            'by_reference' => false,
            'prototype_data' => new FacetBlock(),
            'label' => false,
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['validation_groups' => ['sylius']]);
    }

    public function getBlockPrefix(): string
    {
        return 'akawaka_sylius_open_search_facet_blocks';
    }
}
