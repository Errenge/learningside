<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\PublishFactCommand;
use App\Entity\DailyFact;
use App\Entity\User;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Repository\DailyFactRepository;
use App\Tests\Support\DatabaseKernelTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class PublishFactCommandTest extends DatabaseKernelTestCase
{
    public function testPublishesSubmittedFactWithReviewer(): void
    {
        $admin = $this->createAdmin('admin@example.com');
        $this->createFact('php-1995', ContentStatus::Submitted);

        $tester = new CommandTester($this->service(PublishFactCommand::class));
        $exitCode = $tester->execute(['key' => 'php-1995', '--reviewer' => 'admin@example.com']);

        self::assertSame(Command::SUCCESS, $exitCode);

        $fact = $this->findFact('php-1995');
        self::assertSame(ContentStatus::Published, $fact->getStatus());
        self::assertSame($admin, $fact->getReviewedBy());
        self::assertNotNull($fact->getReviewedAt());
    }

    public function testModeratorCanPublishFact(): void
    {
        $moderator = $this->createUser('mod@example.com', 'SicheresPasswort1!');
        $moderator->addRole(User::ROLE_MODERATOR);
        $this->service(EntityManagerInterface::class)->flush();
        $this->createFact('php-1995', ContentStatus::Submitted);

        $tester = new CommandTester($this->service(PublishFactCommand::class));
        $exitCode = $tester->execute(['key' => 'php-1995', '--reviewer' => 'mod@example.com']);

        self::assertSame(Command::SUCCESS, $exitCode);
        $fact = $this->findFact('php-1995');
        self::assertSame(ContentStatus::Published, $fact->getStatus());
        self::assertSame($moderator, $fact->getReviewedBy());
    }

    public function testRejectsNonAdminReviewer(): void
    {
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $this->createFact('php-1995', ContentStatus::Submitted);

        $tester = new CommandTester($this->service(PublishFactCommand::class));
        $exitCode = $tester->execute(['key' => 'php-1995', '--reviewer' => 'azubi@example.com']);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertSame(ContentStatus::Submitted, $this->findFact('php-1995')->getStatus());
    }

    public function testRejectsUnknownFact(): void
    {
        $this->createAdmin('admin@example.com');

        $tester = new CommandTester($this->service(PublishFactCommand::class));
        $exitCode = $tester->execute(['key' => 'unknown-fact', '--reviewer' => 'admin@example.com']);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('not found', $tester->getDisplay());
    }

    public function testRejectsAlreadyPublishedFact(): void
    {
        $this->createAdmin('admin@example.com');
        $this->createFact('php-1995', ContentStatus::Published);

        $tester = new CommandTester($this->service(PublishFactCommand::class));
        $exitCode = $tester->execute(['key' => 'php-1995', '--reviewer' => 'admin@example.com']);

        self::assertSame(Command::FAILURE, $exitCode);
    }

    private function createAdmin(string $email): User
    {
        $user = $this->createUser($email, 'SicheresPasswort1!');
        $user->addRole(User::ROLE_ADMIN);
        $this->service(EntityManagerInterface::class)->flush();

        return $user;
    }

    private function createFact(string $key, ContentStatus $status): DailyFact
    {
        $entityManager = $this->service(EntityManagerInterface::class);
        $fact = new DailyFact($key, 'Text '.$key, 'Source', ContentSource::Ai, $status);
        $entityManager->persist($fact);
        $entityManager->flush();

        return $fact;
    }

    private function findFact(string $key): DailyFact
    {
        $fact = $this->service(DailyFactRepository::class)->findOneByKey($key);
        self::assertInstanceOf(DailyFact::class, $fact);

        return $fact;
    }
}
