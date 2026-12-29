<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\RegistrationInput;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<RegistrationInput>
 */
final class RegistrationFormType extends AbstractType
{
    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('email', EmailType::class, [
                'label' => 'registration.form.email_label',
                'attr' => ['autocomplete' => 'email'],
            ])
            ->add('displayName', TextType::class, [
                'label' => 'registration.form.name_label',
                'attr' => ['autocomplete' => 'nickname'],
            ])
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'first_options' => [
                    'label' => 'registration.form.password_label',
                    'attr' => ['autocomplete' => 'new-password'],
                    'help' => 'registration.form.password_help',
                ],
                'second_options' => [
                    'label' => 'registration.form.password_repeat_label',
                    'attr' => ['autocomplete' => 'new-password'],
                ],
                'invalid_message' => 'registration.password.mismatch',
            ])
            ->add('acceptLegal', CheckboxType::class, [
                'label' => false,
                'required' => true,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => RegistrationInput::class,
        ]);
    }
}
