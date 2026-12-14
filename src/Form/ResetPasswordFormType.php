<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\ResetPasswordInput;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<ResetPasswordInput>
 */
final class ResetPasswordFormType extends AbstractType
{
    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('plainPassword', RepeatedType::class, [
            'type' => PasswordType::class,
            'first_options' => [
                'label' => 'reset_password.form.password_label',
                'attr' => ['autocomplete' => 'new-password'],
                'help' => 'reset_password.form.password_help',
            ],
            'second_options' => [
                'label' => 'reset_password.form.password_repeat_label',
                'attr' => ['autocomplete' => 'new-password'],
            ],
            'invalid_message' => 'reset_password.password.mismatch',
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ResetPasswordInput::class,
        ]);
    }
}
