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
    message: 'Diese E-Mail-Adresse ist bereits registriert.',
)]
final class RegistrationInput
{
    #[Assert\NotBlank(message: 'Bitte gib deine E-Mail-Adresse ein.')]
    #[Assert\Email(message: 'Bitte gib eine gültige E-Mail-Adresse ein.')]
    #[Assert\Length(max: 180, maxMessage: 'Die E-Mail-Adresse ist zu lang.')]
    public string $email = '';

    #[Assert\NotBlank(message: 'Bitte gib einen Anzeigenamen ein.')]
    #[Assert\Length(
        min: 2,
        max: 100,
        minMessage: 'Der Anzeigename muss mindestens {{ limit }} Zeichen lang sein.',
        maxMessage: 'Der Anzeigename darf höchstens {{ limit }} Zeichen lang sein.',
    )]
    public string $displayName = '';

    #[Assert\NotBlank(message: 'Bitte gib ein Passwort ein.')]
    #[StrongPassword]
    public string $plainPassword = '';
}
