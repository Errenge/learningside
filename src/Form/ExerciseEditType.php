<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\ExerciseEditInput;
use App\Entity\Lesson;
use App\Entity\Topic;
use App\Enum\Difficulty;
use App\Enum\ExerciseType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<ExerciseEditInput>
 */
final class ExerciseEditType extends AbstractType
{
    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $lockTopic = (bool) $options['lock_topic'];
        $lockLesson = (bool) $options['lock_lesson'];

        $builder
            ->add('topic', EntityType::class, [
                'class' => Topic::class,
                'choice_label' => static fn (Topic $topic): string => $topic->getProfession()->getName().' – '.$topic->getTitle(),
                'label' => 'admin.form.exercise.topic',
                'disabled' => $lockTopic,
                'empty_data' => null,
                'trim' => true,
            ])
            ->add('lesson', EntityType::class, [
                'class' => Lesson::class,
                'choice_label' => static fn (Lesson $lesson): string => $lockTopic
                    ? $lesson->getTitle()
                    : $lesson->getTopic()->getTitle().' – '.$lesson->getTitle(),
                'label' => 'admin.form.exercise.lesson',
                'help' => 'admin.form.exercise.lesson_help',
                'required' => false,
                'disabled' => $lockLesson,
                'placeholder' => 'admin.form.exercise.lesson_none',
                'choices' => $options['lesson_choices'],
            ])
            ->add('slug', TextType::class, [
                'label' => 'admin.form.exercise.slug',
                'help' => 'admin.form.exercise.slug_help',
                'trim' => true,
                'empty_data' => '',
            ])
            ->add('type', ChoiceType::class, [
                'label' => 'admin.form.exercise.type',
                'choices' => ExerciseType::cases(),
                'choice_label' => static fn (ExerciseType $type): string => $type->labelKey(),
                'choice_value' => static fn (ExerciseType $type): string => $type->value,
            ])
            ->add('difficulty', ChoiceType::class, [
                'label' => 'admin.form.exercise.difficulty',
                'choices' => Difficulty::cases(),
                'choice_label' => static fn (Difficulty $difficulty): string => $difficulty->labelKey(),
                'choice_value' => static fn (Difficulty $difficulty): string => $difficulty->value,
            ])
            ->add('questionMarkdown', TextareaType::class, [
                'label' => 'admin.form.exercise.question',
                'help' => 'form.markdown_help',
                'attr' => ['rows' => 6],
                'empty_data' => '',
            ])
            ->add('explanationMarkdown', TextareaType::class, [
                'label' => 'admin.form.exercise.explanation',
                'help' => 'form.markdown_help',
                'attr' => ['rows' => 6],
                'empty_data' => '',
            ])
            ->add('sampleSolutionMarkdown', TextareaType::class, [
                'label' => 'admin.form.exercise.sample_solution',
                'help' => 'admin.form.exercise.sample_solution_help',
                'required' => false,
                'attr' => ['rows' => 6],
                'empty_data' => '',
            ])
            ->add('options', CollectionType::class, [
                'label' => false,
                'entry_type' => ExerciseOptionType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'prototype' => true,
                'by_reference' => false,
                'keep_as_list' => true,
                'entry_options' => ['label' => false],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ExerciseEditInput::class,
            'translation_domain' => 'messages',
            'lock_topic' => false,
            'lock_lesson' => false,
            'lesson_choices' => null,
        ]);
        $resolver->setAllowedTypes('lock_topic', 'bool');
        $resolver->setAllowedTypes('lock_lesson', 'bool');
        $resolver->setAllowedTypes('lesson_choices', ['null', 'array']);
    }
}
