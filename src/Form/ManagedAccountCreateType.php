<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\ManagedAccountCreateInput;
use App\Entity\LearningGroup;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<ManagedAccountCreateInput>
 */
final class ManagedAccountCreateType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $groups = $options['groups'];
        \assert(\is_array($groups));

        $builder
            ->add('displayName', TextType::class, [
                'label' => 'groups.account.display_name',
                'empty_data' => '',
            ])
            ->add('learningGroup', EntityType::class, [
                'class' => LearningGroup::class,
                'label' => 'groups.account.group',
                'required' => false,
                'placeholder' => 'groups.account.no_group',
                'choice_label' => 'name',
                'choices' => $groups,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ManagedAccountCreateInput::class,
            'translation_domain' => 'messages',
            'groups' => [],
        ]);
        $resolver->setAllowedTypes('groups', 'array');
    }
}
