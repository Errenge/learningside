<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\LearningGroupInput;
use App\Enum\LearningGroupKind;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<LearningGroupInput>
 */
final class LearningGroupType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'groups.form.name',
                'empty_data' => '',
            ])
            ->add('kind', ChoiceType::class, [
                'label' => 'groups.form.kind',
                'choices' => LearningGroupKind::cases(),
                'choice_label' => static fn (LearningGroupKind $kind): string => $kind->labelKey(),
                'choice_value' => static fn (LearningGroupKind $kind): string => $kind->value,
            ])
            ->add('schoolYear', TextType::class, [
                'label' => 'groups.form.school_year',
                'required' => false,
                'empty_data' => null,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => LearningGroupInput::class,
            'translation_domain' => 'messages',
        ]);
    }
}
