<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\SeedDemoDataCommand;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Tests\Support\DatabaseKernelTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class SeedDemoDataCommandTest extends DatabaseKernelTestCase
{
    public function testCreatesAdminAndDemoUser(): void
    {
        $tester = new CommandTester($this->service(SeedDemoDataCommand::class));

        $exitCode = $tester->execute([]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('Demo-Konto', $tester->getDisplay());

        $admin = $this->service(UserRepository::class)->findOneByEmail('admin@learningside.local');
        self::assertNotNull($admin);
        self::assertContains(User::ROLE_ADMIN, $admin->getRoles());
        self::assertTrue($admin->isEmailVerified());
        self::assertSame('Admin (Demo)', $admin->getDisplayName());

        $passwordHasher = $this->service(UserPasswordHasherInterface::class);
        self::assertTrue($passwordHasher->isPasswordValid($admin, 'Admin!Test2026'));

        $azubi = $this->service(UserRepository::class)->findOneByEmail('azubi@learningside.local');
        self::assertNotNull($azubi);
        self::assertSame([User::ROLE_USER], $azubi->getRoles());
        self::assertTrue($azubi->isEmailVerified());
        self::assertTrue($passwordHasher->isPasswordValid($azubi, 'Azubi!Test2026'));
    }

    public function testSeedingIsIdempotent(): void
    {
        $repository = $this->service(UserRepository::class);

        $firstRun = new CommandTester($this->service(SeedDemoDataCommand::class));
        $firstRun->execute([]);

        $secondRun = new CommandTester($this->service(SeedDemoDataCommand::class));
        $exitCode = $secondRun->execute([]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('bereits vorhanden', $secondRun->getDisplay());
        self::assertSame(2, $repository->count([]));
    }

    public function testRefusesToRunOutsideDevAndTest(): void
    {
        $command = new SeedDemoDataCommand(
            $this->service(UserRepository::class),
            $this->service(EntityManagerInterface::class),
            $this->service(UserPasswordHasherInterface::class),
            'prod',
        );

        $tester = new CommandTester($command);
        $exitCode = $tester->execute([]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('must not be created', $tester->getDisplay());
        self::assertSame(0, $this->service(UserRepository::class)->count([]));
    }
}
