<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\LessonCreateInput;
use App\Entity\Topic;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<LessonCreateInput>
 */
final class LessonCreateType extends AbstractType
{
    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('topic', EntityType::class, [
                'class' => Topic::class,
                'choice_label' => static fn (Topic $topic): string => $topic->getProfession()->getName().' – '.$topic->getTitle(),
                'label' => 'admin.form.lesson.topic',
            ])
            ->add('slug', TextType::class, [
                'label' => 'admin.form.lesson.slug',
                'help' => 'admin.form.lesson.slug_help',
                'empty_data' => '',
            ])
            ->add('title', TextType::class, [
                'label' => 'admin.form.lesson.title',
                'empty_data' => '',
            ])
            ->add('bodyMarkdown', TextareaType::class, [
                'label' => 'admin.form.lesson.body',
                'help' => 'form.markdown_help',
                'attr' => ['rows' => 18],
                'empty_data' => '',
            ])
            ->add('sortOrder', IntegerType::class, [
                'label' => 'admin.form.lesson.sort_order',
                'empty_data' => 0,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => LessonCreateInput::class,
            'translation_domain' => 'messages',
        ]);
    }
}
