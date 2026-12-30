<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\LearningGroup;
use App\Enum\LearningGroupKind;
use App\Repository\InviteRepository;
use App\Repository\UserRepository;
use App\Service\InviteService;
use App\Tests\Support\DatabaseKernelTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class InviteServiceTest extends DatabaseKernelTestCase
{
    public function testFailedMailRemovesPendingInvite(): void
    {
        $entityManager = $this->service(EntityManagerInterface::class);
        $manager = $this->createUser('manager@example.com', 'Manager!Pass2026');
        $group = new LearningGroup('FIAE', LearningGroupKind::School, $manager, '2026');
        $entityManager->persist($group);
        $entityManager->flush();

        $failingMailer = new class implements MailerInterface {
            public function send(RawMessage $message, ?\Symfony\Component\Mailer\Envelope $envelope = null): void
            {
                throw new TransportException('SMTP unavailable.');
            }
        };

        $service = new InviteService(
            $entityManager,
            $this->service(UserRepository::class),
            $this->service(InviteRepository::class),
            $failingMailer,
            $this->service(UrlGeneratorInterface::class),
            $this->service(TranslatorInterface::class),
            $this->service(UserPasswordHasherInterface::class),
            'noreply@example.test',
            604800,
        );

        try {
            $service->createInvite($manager, 'schueler@example.com', 'Max Mustermann', $group);
            self::fail('Expected TransportException was not thrown.');
        } catch (TransportException) {
            // Expected.
        }

        self::assertSame(0, $this->service(InviteRepository::class)->count([]));
    }
}
