<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\ExerciseOptionInput;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<ExerciseOptionInput>
 */
final class ExerciseOptionType extends AbstractType
{
    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('text', TextType::class, [
                'label' => 'admin.form.exercise.option_text',
                'required' => false,
                'empty_data' => '',
            ])
            ->add('isCorrect', CheckboxType::class, [
                'label' => 'admin.form.exercise.option_correct',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ExerciseOptionInput::class,
            'translation_domain' => 'messages',
        ]);
    }
}
