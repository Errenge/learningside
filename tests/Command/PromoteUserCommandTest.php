<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\PromoteUserCommand;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Tests\Support\DatabaseKernelTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class PromoteUserCommandTest extends DatabaseKernelTestCase
{
    public function testAddsAndRemovesRole(): void
    {
        $entityManager = $this->service(EntityManagerInterface::class);
        $hasher = $this->service(UserPasswordHasherInterface::class);
        $user = new User('manager@example.com', 'Manager');
        $user->setPasswordHash($hasher->hashPassword($user, 'SicheresPasswort1!'));
        $entityManager->persist($user);
        $entityManager->flush();

        $tester = new CommandTester($this->service(PromoteUserCommand::class));
        $exitCode = $tester->execute([
            'identifier' => 'manager@example.com',
            'role' => 'ROLE_GROUP_MANAGER',
        ]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('granted', $tester->getDisplay());

        $users = $this->service(UserRepository::class);
        $reloaded = $users->findOneByEmail('manager@example.com');
        self::assertInstanceOf(User::class, $reloaded);
        self::assertContains(User::ROLE_GROUP_MANAGER, $reloaded->getRoles());

        $tester = new CommandTester($this->service(PromoteUserCommand::class));
        $exitCode = $tester->execute([
            'identifier' => 'manager@example.com',
            'role' => 'ROLE_GROUP_MANAGER',
            '--remove' => true,
        ]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('removed', $tester->getDisplay());
        $entityManager->clear();
        $reloaded = $users->findOneByEmail('manager@example.com');
        self::assertInstanceOf(User::class, $reloaded);
        self::assertNotContains(User::ROLE_GROUP_MANAGER, $reloaded->getRoles());
    }

    public function testRejectsUnknownRoleAndUnknownUser(): void
    {
        $tester = new CommandTester($this->service(PromoteUserCommand::class));

        self::assertSame(Command::FAILURE, $tester->execute([
            'identifier' => 'missing@example.com',
            'role' => 'ROLE_UNKNOWN',
        ]));
        self::assertStringContainsString('Unknown role', $tester->getDisplay());

        self::assertSame(Command::FAILURE, $tester->execute([
            'identifier' => 'missing@example.com',
            'role' => 'ROLE_GROUP_MANAGER',
        ]));
        self::assertStringContainsString('No user found', $tester->getDisplay());
    }
}
