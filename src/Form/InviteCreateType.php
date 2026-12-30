<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\InviteCreateInput;
use App\Entity\LearningGroup;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<InviteCreateInput>
 */
final class InviteCreateType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $groups = $options['groups'];
        \assert(\is_array($groups));

        $builder
            ->add('email', EmailType::class, [
                'label' => 'groups.invite.email',
                'empty_data' => '',
            ])
            ->add('displayName', TextType::class, [
                'label' => 'groups.invite.display_name',
                'required' => false,
                'empty_data' => null,
            ])
            ->add('learningGroup', EntityType::class, [
                'class' => LearningGroup::class,
                'label' => 'groups.invite.group',
                'required' => false,
                'placeholder' => 'groups.invite.no_group',
                'choice_label' => 'name',
                'choices' => $groups,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => InviteCreateInput::class,
            'translation_domain' => 'messages',
            'groups' => [],
        ]);
        $resolver->setAllowedTypes('groups', 'array');
    }
}
