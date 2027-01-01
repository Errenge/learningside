<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\UploadCategorizeInput;
use App\Entity\Profession;
use App\Entity\Topic;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<UploadCategorizeInput>
 */
final class UploadCategorizeType extends AbstractType
{
    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('profession', EntityType::class, [
                'class' => Profession::class,
                'choice_label' => static fn (Profession $profession): string => $profession->getName(),
                'label' => 'admin.uploads.form.profession',
                'required' => false,
                'placeholder' => 'admin.uploads.form.profession_none',
                'empty_data' => null,
                'choices' => $options['profession_choices'],
            ])
            ->add('topic', EntityType::class, [
                'class' => Topic::class,
                'choice_label' => static fn (Topic $topic): string => $topic->getProfession()->getName().' – '.$topic->getTitle(),
                'label' => 'admin.uploads.form.topic',
                'required' => false,
                'placeholder' => 'admin.uploads.form.topic_none',
                'empty_data' => null,
                'choices' => $options['topic_choices'],
            ])
            ->add('assignedTo', EntityType::class, [
                'class' => User::class,
                'choice_label' => static fn (User $user): string => $user->getDisplayName(),
                'label' => 'admin.uploads.form.assigned_to',
                'required' => false,
                'placeholder' => 'admin.uploads.form.assigned_none',
                'empty_data' => null,
                'choices' => $options['staff_choices'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => UploadCategorizeInput::class,
            'translation_domain' => 'messages',
            'profession_choices' => [],
            'topic_choices' => [],
            'staff_choices' => [],
        ]);
        $resolver->setAllowedTypes('profession_choices', 'array');
        $resolver->setAllowedTypes('topic_choices', 'array');
        $resolver->setAllowedTypes('staff_choices', 'array');
    }
}
