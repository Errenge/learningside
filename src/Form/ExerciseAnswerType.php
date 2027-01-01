<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Exercise;
use App\Entity\ExerciseOption;
use App\Enum\ExerciseType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<array<string, mixed>>
 */
final class ExerciseAnswerType extends AbstractType
{
    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Exercise $exercise */
        $exercise = $options['exercise'];

        if (ExerciseType::Freetext === $exercise->getType()) {
            $builder->add('answerText', TextareaType::class, [
                'label' => 'exercise.answer.text_label',
                'help' => 'exercise.answer.text_help',
                'required' => true,
                'empty_data' => '',
                'attr' => ['rows' => 6],
                'constraints' => [
                    new Assert\NotBlank(message: 'exercise.answer.text_required'),
                    new Assert\Length(max: 5000, maxMessage: 'exercise.answer.text_too_long'),
                ],
            ]);

            return;
        }

        $multiple = ExerciseType::McMultiple === $exercise->getType();

        $builder->add('selectedOptions', ChoiceType::class, [
            'choices' => array_values($exercise->getOptions()->toArray()),
            'choice_value' => static fn (?ExerciseOption $option): string => null !== $option ? $option->getId()->toRfc4122() : '',
            'choice_label' => static fn (?ExerciseOption $option): string => $option?->getText() ?? '',
            'multiple' => $multiple,
            'expanded' => true,
            'required' => true,
            'label' => 'exercise.answer.label',
            'constraints' => [
                $multiple
                    ? new Assert\Count(min: 1, minMessage: 'exercise.answer.required')
                    : new Assert\NotBlank(message: 'exercise.answer.required'),
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'exercise' => null,
            'translation_domain' => 'messages',
        ]);
        $resolver->setAllowedTypes('exercise', Exercise::class);
    }
}
