<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\User;
use App\Validator\StrongPassword;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[UniqueEntity(
    fields: ['email'],
    entityClass: User::class,
    message: 'registration.email.duplicate',
)]
final class RegistrationInput
{
    #[Assert\NotBlank(message: 'registration.email.blank')]
    #[Assert\Email(message: 'registration.email.invalid')]
    #[Assert\Length(max: 180, maxMessage: 'registration.email.too_long')]
    public string $email = '';

    #[Assert\NotBlank(message: 'registration.display_name.blank')]
    #[Assert\Length(
        min: 2,
        max: 100,
        minMessage: 'registration.display_name.too_short',
        maxMessage: 'registration.display_name.too_long',
    )]
    public string $displayName = '';

    #[Assert\NotBlank(message: 'registration.password.blank')]
    #[StrongPassword]
    public string $plainPassword = '';

    #[Assert\IsTrue(message: 'registration.accept_legal.required')]
    public bool $acceptLegal = false;
}
