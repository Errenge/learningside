<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\LessonEditInput;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<LessonEditInput>
 */
final class LessonEditType extends AbstractType
{
    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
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
            'data_class' => LessonEditInput::class,
            'translation_domain' => 'messages',
        ]);
    }
}
