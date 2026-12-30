<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\ExpireInvitesCommand;
use App\Entity\Invite;
use App\Enum\InviteStatus;
use App\Repository\InviteRepository;
use App\Tests\Support\DatabaseKernelTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class ExpireInvitesCommandTest extends DatabaseKernelTestCase
{
    public function testExpiresAndAnonymizesPendingInvitesOnly(): void
    {
        $entityManager = $this->service(EntityManagerInterface::class);
        $manager = $this->createUser('manager@example.com', 'Manager!Pass2026');

        $expired = new Invite('expired@example.com', $manager, hash('sha256', 'expired-token'), new \DateTimeImmutable('-1 hour'), null, 'Expired Name');
        $active = new Invite('active@example.com', $manager, hash('sha256', 'active-token'), new \DateTimeImmutable('+1 day'), null, 'Active Name');
        $entityManager->persist($expired);
        $entityManager->persist($active);
        $entityManager->flush();
        $expiredId = $expired->getId()->toRfc4122();
        $activeId = $active->getId()->toRfc4122();
        $invites = $this->service(InviteRepository::class);
        $entityManager->clear();

        $tester = new CommandTester($this->service(ExpireInvitesCommand::class));
        $exitCode = $tester->execute([]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('1 expired invitation(s) anonymized', $tester->getDisplay());

        $reloadedExpired = $invites->findOneById($expiredId);
        self::assertInstanceOf(Invite::class, $reloadedExpired);
        self::assertSame(InviteStatus::Expired, $reloadedExpired->getStatus());
        self::assertNotSame('expired@example.com', $reloadedExpired->getEmail());
        self::assertNull($reloadedExpired->getDisplayName());
        self::assertSame(hash('sha256', 'expired-token'), $reloadedExpired->getTokenHash());

        $reloadedActive = $invites->findOneById($activeId);
        self::assertInstanceOf(Invite::class, $reloadedActive);
        self::assertSame(InviteStatus::Pending, $reloadedActive->getStatus());
        self::assertSame('active@example.com', $reloadedActive->getEmail());
    }
}
