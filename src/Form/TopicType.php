<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\TopicInput;
use App\Entity\Profession;
use App\Enum\TopicArea;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<TopicInput>
 */
final class TopicType extends AbstractType
{
    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $lockIdentity = (bool) $options['lock_identity'];

        $builder
            ->add('profession', EntityType::class, [
                'class' => Profession::class,
                'choice_label' => 'name',
                'label' => 'admin.form.topic.profession',
                'disabled' => $lockIdentity,
            ])
            ->add('area', ChoiceType::class, [
                'label' => 'admin.form.topic.area',
                'choices' => TopicArea::cases(),
                'choice_label' => static fn (TopicArea $area): string => $area->labelKey(),
                'choice_value' => static fn (TopicArea $area): string => $area->value,
            ])
            ->add('slug', TextType::class, [
                'label' => 'admin.form.topic.slug',
                'disabled' => $lockIdentity,
                'help' => $lockIdentity ? null : 'admin.form.topic.slug_help',
                'empty_data' => '',
            ])
            ->add('title', TextType::class, [
                'label' => 'admin.form.topic.title',
                'empty_data' => '',
            ])
            ->add('description', TextareaType::class, [
                'label' => 'admin.form.topic.description',
                'required' => false,
                'attr' => ['rows' => 3],
                'empty_data' => null,
            ])
            ->add('lfNumber', IntegerType::class, [
                'label' => 'admin.form.topic.lf_number',
                'required' => false,
                'empty_data' => null,
            ])
            ->add('sortOrder', IntegerType::class, [
                'label' => 'admin.form.topic.sort_order',
                'empty_data' => 0,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TopicInput::class,
            'translation_domain' => 'messages',
            'lock_identity' => false,
        ]);
        $resolver->setAllowedTypes('lock_identity', 'bool');
    }
}
