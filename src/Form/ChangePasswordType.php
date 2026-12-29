<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\ChangePasswordInput;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<ChangePasswordInput>
 */
final class ChangePasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['include_current_password']) {
            $builder->add('currentPassword', PasswordType::class, [
                'label' => 'account.password.current_password',
                'attr' => ['autocomplete' => 'current-password'],
            ]);
        }

        $builder
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'first_options' => [
                    'label' => 'account.password.new_password',
                    'attr' => ['autocomplete' => 'new-password'],
                    'help' => 'registration.form.password_help',
                ],
                'second_options' => [
                    'label' => 'account.password.new_password_repeat',
                    'attr' => ['autocomplete' => 'new-password'],
                ],
                'invalid_message' => 'account.password.mismatch',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ChangePasswordInput::class,
            'translation_domain' => 'messages',
            'include_current_password' => true,
        ]);
        $resolver->setAllowedTypes('include_current_password', 'bool');
    }
}
