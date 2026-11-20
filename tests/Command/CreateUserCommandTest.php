<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\CreateUserCommand;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Tests\Support\DatabaseKernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class CreateUserCommandTest extends DatabaseKernelTestCase
{
    public function testCreatesVerifiedAdminUser(): void
    {
        $tester = new CommandTester($this->service(CreateUserCommand::class));
        $tester->setInputs(['SicheresPasswort1!']);

        $exitCode = $tester->execute([
            'email' => 'Admin@Example.com',
            'display-name' => 'Gerde',
            '--admin' => true,
        ]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('created', $tester->getDisplay());

        $user = $this->service(UserRepository::class)->findOneByEmail('admin@example.com');
        self::assertNotNull($user);
        self::assertSame('Gerde', $user->getDisplayName());
        self::assertTrue($user->isEmailVerified());
        self::assertContains(User::ROLE_ADMIN, $user->getRoles());
        self::assertNotSame('SicheresPasswort1!', $user->getPassword());
    }

    public function testDisplayNameDefaultsToEmailPrefix(): void
    {
        $tester = new CommandTester($this->service(CreateUserCommand::class));
        $tester->setInputs(['SicheresPasswort1!']);

        $tester->execute(['email' => 'max.mustermann@example.com']);

        $user = $this->service(UserRepository::class)->findOneByEmail('max.mustermann@example.com');
        self::assertNotNull($user);
        self::assertSame('max.mustermann', $user->getDisplayName());
    }

    public function testRejectsDuplicateEmail(): void
    {
        $this->createUser('admin@example.com', 'SicheresPasswort1!');

        $tester = new CommandTester($this->service(CreateUserCommand::class));
        $tester->setInputs(['SicheresPasswort1!']);

        $exitCode = $tester->execute(['email' => 'admin@example.com']);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('already exists', $tester->getDisplay());
    }

    public function testRejectsWeakPassword(): void
    {
        $tester = new CommandTester($this->service(CreateUserCommand::class));
        $tester->setInputs(['schwach']);

        $exitCode = $tester->execute(['email' => 'admin@example.com']);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertNull($this->service(UserRepository::class)->findOneByEmail('admin@example.com'));
    }

    public function testRequiresInteractiveMode(): void
    {
        $tester = new CommandTester($this->service(CreateUserCommand::class));

        $exitCode = $tester->execute(['email' => 'admin@example.com'], ['interactive' => false]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('interactively', $tester->getDisplay());
    }
}
