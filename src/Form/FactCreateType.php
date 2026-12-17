<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\FactCreateInput;
use App\Entity\Profession;
use App\Enum\ContentSource;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<FactCreateInput>
 */
final class FactCreateType extends AbstractType
{
    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('key', TextType::class, [
                'label' => 'admin.form.fact.key',
                'help' => 'admin.form.fact.key_help',
                'empty_data' => '',
            ])
            ->add('profession', EntityType::class, [
                'class' => Profession::class,
                'choice_label' => 'name',
                'label' => 'admin.form.fact.profession',
                'required' => false,
            ])
            ->add('text', TextareaType::class, [
                'label' => 'admin.form.fact.text',
                'attr' => ['rows' => 3],
                'empty_data' => '',
            ])
            ->add('source', TextType::class, [
                'label' => 'admin.form.fact.source',
                'empty_data' => '',
            ])
            ->add('sourceUrl', UrlType::class, [
                'label' => 'admin.form.fact.source_url',
                'required' => false,
                'empty_data' => null,
            ])
            ->add('origin', ChoiceType::class, [
                'label' => 'admin.form.fact.origin',
                'choices' => ContentSource::cases(),
                'choice_label' => static fn (ContentSource $source): string => $source->labelKey(),
                'choice_value' => static fn (ContentSource $source): string => $source->value,
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'admin.form.fact.active',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => FactCreateInput::class,
            'translation_domain' => 'messages',
        ]);
    }
}
