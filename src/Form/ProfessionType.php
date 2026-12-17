<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\ProfessionInput;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<ProfessionInput>
 */
final class ProfessionType extends AbstractType
{
    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $lockSlug = (bool) $options['lock_slug'];

        $builder
            ->add('slug', TextType::class, [
                'label' => 'admin.form.profession.slug',
                'disabled' => $lockSlug,
                'help' => $lockSlug ? null : 'admin.form.profession.slug_help',
                'empty_data' => '',
            ])
            ->add('name', TextType::class, [
                'label' => 'admin.form.profession.name',
                'empty_data' => '',
            ])
            ->add('description', TextareaType::class, [
                'label' => 'admin.form.profession.description',
                'required' => false,
                'attr' => ['rows' => 3],
                'empty_data' => null,
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'admin.form.profession.active',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ProfessionInput::class,
            'translation_domain' => 'messages',
            'lock_slug' => false,
        ]);
        $resolver->setAllowedTypes('lock_slug', 'bool');
    }
}
