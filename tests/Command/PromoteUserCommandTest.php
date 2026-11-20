<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\PromoteUserCommand;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Tests\Support\DatabaseKernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class PromoteUserCommandTest extends DatabaseKernelTestCase
{
    public function testAddsRole(): void
    {
        $this->createUser('admin@example.com', 'SicheresPasswort1!');

        $tester = new CommandTester($this->service(PromoteUserCommand::class));
        $exitCode = $tester->execute(['email' => 'admin@example.com', 'role' => 'role_admin']);

        self::assertSame(Command::SUCCESS, $exitCode);

        $user = $this->findUser('admin@example.com');
        self::assertNotNull($user);
        self::assertContains(User::ROLE_ADMIN, $user->getRoles());
    }

    public function testRemovesRole(): void
    {
        $user = $this->createUser('admin@example.com', 'SicheresPasswort1!');
        $user->addRole(User::ROLE_ADMIN);
        $this->service(\Doctrine\ORM\EntityManagerInterface::class)->flush();

        $tester = new CommandTester($this->service(PromoteUserCommand::class));
        $tester->execute(['email' => 'admin@example.com', 'role' => User::ROLE_ADMIN, '--remove' => true]);

        $updated = $this->findUser('admin@example.com');
        self::assertNotNull($updated);
        self::assertNotContains(User::ROLE_ADMIN, $updated->getRoles());
    }

    public function testRejectsUnknownRole(): void
    {
        $this->createUser('admin@example.com', 'SicheresPasswort1!');

        $tester = new CommandTester($this->service(PromoteUserCommand::class));
        $exitCode = $tester->execute(['email' => 'admin@example.com', 'role' => 'ROLE_SUPERUSER']);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('Unknown role', $tester->getDisplay());
    }

    public function testRejectsUnknownUser(): void
    {
        $tester = new CommandTester($this->service(PromoteUserCommand::class));
        $exitCode = $tester->execute(['email' => 'niemand@example.com', 'role' => User::ROLE_ADMIN]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('No user found', $tester->getDisplay());
    }

    private function findUser(string $email): ?User
    {
        return $this->service(UserRepository::class)->findOneByEmail($email);
    }
}
