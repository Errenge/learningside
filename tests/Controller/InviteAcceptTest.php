<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Invite;
use App\Entity\LearningGroup;
use App\Entity\User;
use App\Enum\InviteStatus;
use App\Enum\LearningGroupKind;
use App\Repository\InviteRepository;
use App\Repository\UserRepository;
use App\Tests\Support\DatabaseWebTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class InviteAcceptTest extends DatabaseWebTestCase
{
    public function testInvitedPersonAcceptsInviteAndCanLogIn(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();
        $group = $this->createGroup($manager);
        [$invite, $rawToken] = $this->createInvite('schueler@example.com', $manager, $group, 'Max Mustermann');

        $crawler = $client->request('GET', '/invite/'.$rawToken);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Activate account');
        self::assertSelectorTextContains('body', 'schueler@example.com');
        self::assertSame('Max Mustermann', $crawler->filter('input[name="invite_accept[displayName]"]')->attr('value'));

        $client->submit($crawler->selectButton('Activate account')->form([
            'invite_accept[displayName]' => 'Max Mustermann',
            'invite_accept[plainPassword][first]' => 'NeuesPasswort2!',
            'invite_accept[plainPassword][second]' => 'NeuesPasswort2!',
            'invite_accept[acceptLegal]' => '1',
        ]));
        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Your account has been activated.');

        $entityManager = $this->entityManager();
        $entityManager->clear();
        $invites = self::getContainer()->get(InviteRepository::class);
        self::assertInstanceOf(InviteRepository::class, $invites);
        $reloadedInvite = $invites->findOneById($invite->getId()->toRfc4122());
        self::assertInstanceOf(Invite::class, $reloadedInvite);
        self::assertSame(InviteStatus::Accepted, $reloadedInvite->getStatus());
        self::assertNotNull($reloadedInvite->getAcceptedAt());
        self::assertNotSame('schueler@example.com', $reloadedInvite->getEmail());
        self::assertNull($reloadedInvite->getDisplayName());
        self::assertNull($reloadedInvite->getLearningGroup());
        self::assertSame(hash('sha256', $rawToken), $reloadedInvite->getTokenHash());

        $users = self::getContainer()->get(UserRepository::class);
        self::assertInstanceOf(UserRepository::class, $users);
        $user = $users->findOneByEmail('schueler@example.com');
        self::assertInstanceOf(User::class, $user);
        self::assertTrue($user->isEmailVerified());
        self::assertSame('Max Mustermann', $user->getDisplayName());
        self::assertSame($group->getId()->toRfc4122(), $user->getLearningGroup()?->getId()->toRfc4122());
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertInstanceOf(UserPasswordHasherInterface::class, $hasher);
        self::assertTrue($hasher->isPasswordValid($user, 'NeuesPasswort2!'));

        $this->login($client, 'schueler@example.com', 'NeuesPasswort2!');
        self::assertResponseRedirects('/');

        $client->request('GET', '/invite/'.$rawToken);
        self::assertResponseStatusCodeSame(410);
        self::assertSelectorTextContains('body', 'This invitation has already been accepted.');
    }

    public function testAcceptedInvitedAccountAppearsInGroupMembers(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();
        $group = $this->createGroup($manager);
        [$invite, $rawToken] = $this->createInvite('schueler@example.com', $manager, $group, 'Max Mustermann');

        $crawler = $client->request('GET', '/invite/'.$rawToken);
        $client->submit($crawler->selectButton('Activate account')->form([
            'invite_accept[displayName]' => 'Max Mustermann',
            'invite_accept[plainPassword][first]' => 'NeuesPasswort2!',
            'invite_accept[plainPassword][second]' => 'NeuesPasswort2!',
            'invite_accept[acceptLegal]' => '1',
        ]));
        self::assertResponseRedirects('/login');

        $this->login($client, 'manager@example.com', 'Manager!Pass2026');
        $client->followRedirect();
        $client->request('GET', '/groups/'.$group->getId()->toRfc4122());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Max Mustermann');
        self::assertSelectorTextContains('body', 'schueler@example.com');
    }

    public function testInvalidRevokedAndExpiredInvitesAreRejected(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();

        [$revoked, $revokedToken] = $this->createInvite('revoked@example.com', $manager, null);
        $revoked->revoke();
        $this->entityManager()->flush();
        [$expired, $expiredToken] = $this->createInvite('expired@example.com', $manager, null, null, new \DateTimeImmutable('-1 hour'));

        $client->request('GET', '/invite/'.str_repeat('a', 64));
        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('body', 'This invitation link is invalid.');

        $client->request('GET', '/invite/'.$revokedToken);
        self::assertResponseStatusCodeSame(410);
        self::assertSelectorTextContains('body', 'This invitation has been revoked.');

        $client->request('GET', '/invite/'.$expiredToken);
        self::assertResponseStatusCodeSame(410);
        self::assertSelectorTextContains('body', 'This invitation has expired.');
        $this->entityManager()->clear();
        $invites = self::getContainer()->get(InviteRepository::class);
        self::assertInstanceOf(InviteRepository::class, $invites);
        $reloaded = $invites->findOneById($expired->getId()->toRfc4122());
        self::assertInstanceOf(Invite::class, $reloaded);
        self::assertSame(InviteStatus::Expired, $reloaded->getStatus());
        self::assertNotSame('expired@example.com', $reloaded->getEmail());
        self::assertNull($reloaded->getDisplayName());
        self::assertNull($reloaded->getLearningGroup());
        self::assertSame(hash('sha256', $expiredToken), $reloaded->getTokenHash());
    }

    public function testAcceptRequiresStrongPasswordAndLegalConsent(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();
        [$invite, $rawToken] = $this->createInvite('schueler@example.com', $manager, null, 'Max Mustermann');

        $crawler = $client->request('GET', '/invite/'.$rawToken);
        $crawler = $client->submit($crawler->selectButton('Activate account')->form([
            'invite_accept[displayName]' => 'Max Mustermann',
            'invite_accept[plainPassword][first]' => 'NeuesPasswort2!',
            'invite_accept[plainPassword][second]' => 'NeuesPasswort2!',
        ]));
        self::assertSelectorTextContains('body', 'Please accept the Terms of Use and acknowledge the Privacy Policy.');

        $client->submit($crawler->selectButton('Activate account')->form([
            'invite_accept[displayName]' => 'Max Mustermann',
            'invite_accept[plainPassword][first]' => 'kurz',
            'invite_accept[plainPassword][second]' => 'kurz',
            'invite_accept[acceptLegal]' => '1',
        ]));
        self::assertSelectorTextContains('body', 'The password must be at least 10 characters long and contain upper and lower case letters and a special character.');

        $users = self::getContainer()->get(UserRepository::class);
        self::assertInstanceOf(UserRepository::class, $users);
        self::assertNull($users->findOneByEmail('schueler@example.com'));
        $this->entityManager()->clear();
        $invites = self::getContainer()->get(InviteRepository::class);
        self::assertInstanceOf(InviteRepository::class, $invites);
        $reloaded = $invites->findOneById($invite->getId()->toRfc4122());
        self::assertInstanceOf(Invite::class, $reloaded);
        self::assertSame(InviteStatus::Pending, $reloaded->getStatus());
    }

    public function testArchivedGroupIsNotAssignedOnAcceptance(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();
        $group = $this->createGroup($manager);
        [$invite, $rawToken] = $this->createInvite('schueler@example.com', $manager, $group, 'Max Mustermann');
        $group->archive();
        $this->entityManager()->flush();

        $crawler = $client->request('GET', '/invite/'.$rawToken);
        $client->submit($crawler->selectButton('Activate account')->form([
            'invite_accept[displayName]' => 'Max Mustermann',
            'invite_accept[plainPassword][first]' => 'NeuesPasswort2!',
            'invite_accept[plainPassword][second]' => 'NeuesPasswort2!',
            'invite_accept[acceptLegal]' => '1',
        ]));
        self::assertResponseRedirects('/login');

        $this->entityManager()->clear();
        $users = self::getContainer()->get(UserRepository::class);
        self::assertInstanceOf(UserRepository::class, $users);
        $user = $users->findOneByEmail('schueler@example.com');
        self::assertInstanceOf(User::class, $user);
        self::assertNull($user->getLearningGroup());
        $invites = self::getContainer()->get(InviteRepository::class);
        self::assertInstanceOf(InviteRepository::class, $invites);
        $reloaded = $invites->findOneById($invite->getId()->toRfc4122());
        self::assertInstanceOf(Invite::class, $reloaded);
        self::assertNotNull($reloaded->getAcceptedAt());
    }

    public function testAcceptFailsIfEmailIsAlreadyRegistered(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();
        [$invite, $rawToken] = $this->createInvite('schueler@example.com', $manager, null, 'Max Mustermann');
        $this->createUser('schueler@example.com', 'SicheresPasswort1!');

        $crawler = $client->request('GET', '/invite/'.$rawToken);
        $client->submit($crawler->selectButton('Activate account')->form([
            'invite_accept[displayName]' => 'Max Mustermann',
            'invite_accept[plainPassword][first]' => 'NeuesPasswort2!',
            'invite_accept[plainPassword][second]' => 'NeuesPasswort2!',
            'invite_accept[acceptLegal]' => '1',
        ]));

        self::assertResponseStatusCodeSame(409);
        self::assertSelectorTextContains('body', 'An account with this e-mail address already exists. Please log in instead.');
        $this->entityManager()->clear();
        $invites = self::getContainer()->get(InviteRepository::class);
        self::assertInstanceOf(InviteRepository::class, $invites);
        $reloaded = $invites->findOneById($invite->getId()->toRfc4122());
        self::assertInstanceOf(Invite::class, $reloaded);
        self::assertSame(InviteStatus::Pending, $reloaded->getStatus());
    }

    private function createManager(string $email = 'manager@example.com'): User
    {
        $user = $this->createUser($email, 'Manager!Pass2026');
        $user->addRole(User::ROLE_GROUP_MANAGER);
        $this->entityManager()->flush();

        return $user;
    }

    private function createGroup(User $manager, string $name = 'FIAE 2026A'): LearningGroup
    {
        $group = new LearningGroup($name, LearningGroupKind::School, $manager, '2026');
        $this->entityManager()->persist($group);
        $this->entityManager()->flush();

        return $group;
    }

    /**
     * @return array{0: Invite, 1: string}
     */
    private function createInvite(
        string $email,
        User $manager,
        ?LearningGroup $group,
        ?string $displayName = null,
        ?\DateTimeImmutable $expiresAt = null,
    ): array {
        $rawToken = bin2hex(random_bytes(32));
        $invite = new Invite(
            $email,
            $manager,
            hash('sha256', $rawToken),
            $expiresAt ?? new \DateTimeImmutable('+7 days'),
            $group,
            $displayName,
        );
        $this->entityManager()->persist($invite);
        $this->entityManager()->flush();

        return [$invite, $rawToken];
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
