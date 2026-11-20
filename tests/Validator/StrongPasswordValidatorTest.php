<?php

declare(strict_types=1);

namespace App\Tests\Validator;

use App\Dto\PasswordPolicyInput;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class StrongPasswordValidatorTest extends KernelTestCase
{
    private ValidatorInterface $validator;

    protected function setUp(): void
    {
        self::bootKernel();

        $validator = self::getContainer()->get(ValidatorInterface::class);
        self::assertInstanceOf(ValidatorInterface::class, $validator);
        $this->validator = $validator;
    }

    public function testAcceptsValidPassword(): void
    {
        self::assertCount(0, $this->validate('SicheresPasswort1!'));
    }

    public function testRejectsTooShortPassword(): void
    {
        $violations = $this->validate('Kurz1!');

        self::assertCount(1, $violations);
        self::assertStringContainsString('mindestens 10 Zeichen', (string) $violations->get(0)->getMessage());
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

    private function validate(string $password): \Symfony\Component\Validator\ConstraintViolationListInterface
    {
        $input = new PasswordPolicyInput();
        $input->plainPassword = $password;

        return $this->validator->validate($input);
    }
}
