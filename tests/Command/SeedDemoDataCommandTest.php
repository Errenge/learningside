<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\SeedDemoDataCommand;
use App\Dev\DemoExerciseSeeder;
use App\Entity\LearningGroup;
use App\Entity\User;
use App\Repository\LearningGroupRepository;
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
        self::assertStringContainsString('demo account', $tester->getDisplay());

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

        $teacher = $this->service(UserRepository::class)->findOneByEmail('lehrer@learningside.local');
        self::assertNotNull($teacher);
        self::assertContains(User::ROLE_GROUP_MANAGER, $teacher->getRoles());
        self::assertTrue($passwordHasher->isPasswordValid($teacher, 'Lehrer!Test2026'));

        $group = $this->service(LearningGroupRepository::class)->findOneBy(['manager' => $teacher, 'name' => 'Demo-Gruppe FIAE']);
        self::assertInstanceOf(LearningGroup::class, $group);
    }

    public function testSeedingIsIdempotent(): void
    {
        $repository = $this->service(UserRepository::class);

        (new CommandTester($this->service(SeedDemoDataCommand::class)))->execute([]);

        $secondRun = new CommandTester($this->service(SeedDemoDataCommand::class));
        $exitCode = $secondRun->execute([]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('already exists', $secondRun->getDisplay());
        self::assertStringNotContainsString('Admin!Test2026', $secondRun->getDisplay());
        self::assertStringNotContainsString('Azubi!Test2026', $secondRun->getDisplay());
        self::assertStringNotContainsString('Lehrer!Test2026', $secondRun->getDisplay());
        self::assertSame(3, $repository->count([]));
        self::assertSame(1, $this->service(LearningGroupRepository::class)->count([]));
    }

    public function testSeedingDoesNotModifyExistingAccounts(): void
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = $this->service(EntityManagerInterface::class);
        $passwordHasher = $this->service(UserPasswordHasherInterface::class);

        $existingAdmin = new User('admin@learningside.local', 'Existing Admin');
        $existingAdmin->setPasswordHash($passwordHasher->hashPassword($existingAdmin, 'Existing!Pass2026'));
        $existingAdmin->markEmailVerified();
        $entityManager->persist($existingAdmin);
        $entityManager->flush();

        $tester = new CommandTester($this->service(SeedDemoDataCommand::class));
        $exitCode = $tester->execute([]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('already exists', $tester->getDisplay());
        self::assertStringContainsString('created', $tester->getDisplay());
        self::assertStringNotContainsString('Admin!Test2026', $tester->getDisplay());
        self::assertStringContainsString('Azubi!Test2026', $tester->getDisplay());
        self::assertSame(3, $this->service(UserRepository::class)->count([]));

        /** @var EntityManagerInterface $entityManager */
        $entityManager = $this->service(EntityManagerInterface::class);
        $entityManager->clear();

        $admin = $this->service(UserRepository::class)->findOneByEmail('admin@learningside.local');
        self::assertNotNull($admin);
        self::assertSame('Existing Admin', $admin->getDisplayName());
        self::assertSame([User::ROLE_USER], $admin->getRoles());
        self::assertTrue($passwordHasher->isPasswordValid($admin, 'Existing!Pass2026'));
        self::assertFalse($passwordHasher->isPasswordValid($admin, 'Admin!Test2026'));

        $azubi = $this->service(UserRepository::class)->findOneByEmail('azubi@learningside.local');
        self::assertNotNull($azubi);
        self::assertSame('Azubi (Demo)', $azubi->getDisplayName());
    }

    public function testRefusesToRunOutsideDevAndTest(): void
    {
        $command = new SeedDemoDataCommand(
            $this->service(UserRepository::class),
            $this->service(EntityManagerInterface::class),
            $this->service(UserPasswordHasherInterface::class),
            $this->service(DemoExerciseSeeder::class),
            $this->service(LearningGroupRepository::class),
            'prod',
        );

        $tester = new CommandTester($command);
        $exitCode = $tester->execute([]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('must not be created', $tester->getDisplay());
        self::assertSame(0, $this->service(UserRepository::class)->count([]));
    }
}
