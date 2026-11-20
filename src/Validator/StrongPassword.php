<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class StrongPassword extends Constraint
{
    public string $message = 'Das Passwort muss mindestens 10 Zeichen lang sein und Groß- und Kleinbuchstaben sowie ein Sonderzeichen enthalten.';
}
