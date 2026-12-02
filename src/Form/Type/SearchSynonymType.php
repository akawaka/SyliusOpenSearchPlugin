<?php

declare(strict_types=1);

namespace AKAWAKA\SyliusOpenSearchPlugin\Form\Type;

use AKAWAKA\SyliusOpenSearchPlugin\Entity\SearchSynonym;
use Sylius\Component\Channel\Repository\ChannelRepositoryInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Locale\Model\LocaleInterface;
use Sylius\Resource\Doctrine\Persistence\RepositoryInterface;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class SearchSynonymType extends AbstractType
{
    /**
     * @param ChannelRepositoryInterface<ChannelInterface> $channelRepository
     * @param RepositoryInterface<LocaleInterface>         $localeRepository
     */
    public function __construct(
        private readonly ChannelRepositoryInterface $channelRepository,
        private readonly RepositoryInterface $localeRepository,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $channels = [];
        foreach ($this->channelRepository->findAll() as $channel) {
            $channels[(string) $channel->getName()] = (string) $channel->getCode();
        }

        $locales = [];
        foreach ($this->localeRepository->findAll() as $locale) {
            $locales[(string) ($locale->getName() ?? $locale->getCode())] = (string) $locale->getCode();
        }

        $builder
            ->add('terms', TextType::class, [
                'label' => 'akawaka_sylius_open_search.form.synonym.terms',
                'help' => 'akawaka_sylius_open_search.form.synonym.terms_help',
                'required' => true,
            ])
            ->add('targets', TextType::class, [
                'label' => 'akawaka_sylius_open_search.form.synonym.targets',
                'help' => 'akawaka_sylius_open_search.form.synonym.targets_help',
                'required' => false,
            ])
            ->add('channelCode', ChoiceType::class, [
                'label' => 'akawaka_sylius_open_search.form.synonym.channel',
                'choices' => $channels,
                'placeholder' => 'akawaka_sylius_open_search.form.synonym.all_channels',
                'required' => false,
            ])
            ->add('localeCode', ChoiceType::class, [
                'label' => 'akawaka_sylius_open_search.form.synonym.locale',
                'choices' => $locales,
                'placeholder' => 'akawaka_sylius_open_search.form.synonym.all_locales',
                'required' => false,
            ])
            ->add('enabled', CheckboxType::class, [
                'label' => 'akawaka_sylius_open_search.form.synonym.enabled',
                'required' => false,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SearchSynonym::class,
            'validation_groups' => ['sylius'],
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'akawaka_sylius_open_search_search_synonym';
    }
}
