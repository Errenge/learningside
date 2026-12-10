<?php

declare(strict_types=1);

namespace App\Tests\Validator;

use App\Dto\PasswordPolicyInput;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class StrongPasswordValidatorTest extends \PHPUnit\Framework\TestCase
{
    private ValidatorInterface $validator;

    protected function setUp(): void
    {
        $this->validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();
    }

    public function testAcceptsValidPassword(): void
    {
        self::assertCount(0, $this->validate('SicheresPasswort1!'));
    }

    public function testRejectsTooShortPassword(): void
    {
        $violations = $this->validate('Kurz1!');

        self::assertCount(1, $violations);
        self::assertSame('registration.password.policy', (string) $violations->get(0)->getMessage());
    }

    public function testRejectsPasswordWithoutUppercaseLetter(): void
    {
        self::assertCount(1, $this->validate('nurkleinbuch1!'));
    }

    public function testRejectsPasswordWithoutLowercaseLetter(): void
    {
        self::assertCount(1, $this->validate('NURGROSSBUCH1!'));
    }

    public function testRejectsPasswordWithoutSpecialCharacter(): void
    {
        self::assertCount(1, $this->validate('NurBuchstaben123'));
    }

    public function testRejectsWhitespaceAsOnlySpecialCharacter(): void
    {
        self::assertCount(1, $this->validate('Mit Leerzeichen1'));
    }

    public function testAcceptsExactlyTenCharacters(): void
    {
        self::assertCount(0, $this->validate('Abcdefg1!x'));
    }

    private function validate(string $password): ConstraintViolationListInterface
    {
        $input = new PasswordPolicyInput();
        $input->plainPassword = $password;

        return $this->validator->validate($input);
    }
}
