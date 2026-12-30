<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Invite;
use App\Entity\LearningGroup;
use App\Entity\User;
use App\Enum\InviteStatus;
use App\Enum\LearningGroupKind;
use App\Repository\InviteRepository;
use App\Tests\Support\DatabaseWebTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mime\Email;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class InviteManagementTest extends DatabaseWebTestCase
{
    use MailerAssertionsTrait;

    public function testManagerCreatesInviteSendsEmailAndSeesPendingInvite(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();
        $group = $this->createGroup($manager);
        $groupId = $group->getId()->toRfc4122();
        $this->login($client, 'manager@example.com', 'Manager!Pass2026');
        $client->followRedirect();

        $crawler = $client->request('GET', '/groups/invites/new?group='.$groupId);
        self::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('Send invitation')->form([
            'invite_create[email]' => 'schueler@example.com',
            'invite_create[displayName]' => 'Max Mustermann',
            'invite_create[learningGroup]' => $groupId,
        ]));

        self::assertResponseRedirects('/groups/'.$groupId);
        self::assertEmailCount(1);
        $message = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $message);
        self::assertSame('schueler@example.com', $message->getTo()[0]->getAddress());
        $body = (string) $message->getTextBody();
        self::assertStringContainsString('Max Mustermann', $body);
        self::assertStringContainsString('/invite/', $body);

        if (1 !== preg_match('#https?://[^\s]+/invite/([a-f0-9]{64})#', $body, $matches)) {
            self::fail('No invite URL found in the e-mail body.');
        }
        $rawToken = $matches[1];

        $invites = self::getContainer()->get(InviteRepository::class);
        self::assertInstanceOf(InviteRepository::class, $invites);
        $entityManager = $this->entityManager();
        $entityManager->clear();
        $stored = self::getContainer()->get(InviteRepository::class);
        self::assertInstanceOf(InviteRepository::class, $stored);
        $invite = $stored->findOneByTokenHash(hash('sha256', $rawToken));
        self::assertInstanceOf(Invite::class, $invite);
        self::assertSame(InviteStatus::Pending, $invite->getStatus());
        self::assertNotSame($rawToken, $invite->getTokenHash());
        self::assertSame(hash('sha256', $rawToken), $invite->getTokenHash());
        self::assertSame($manager->getId()->toRfc4122(), $invite->getInvitedBy()->getId()->toRfc4122());
        self::assertSame($groupId, $invite->getLearningGroup()?->getId()->toRfc4122());
        self::assertSame('Max Mustermann', $invite->getDisplayName());

        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('body', 'Invitation sent.');
        self::assertSelectorTextContains('body', 'schueler@example.com');

        $crawler = $client->request('GET', '/groups');
        self::assertSelectorTextContains('body', 'Pending invitations');
        self::assertSelectorTextContains('body', 'schueler@example.com');

        $client->submit($crawler->selectButton('Revoke')->form());
        self::assertResponseRedirects('/groups/'.$groupId);
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Invitation revoked.');

        $entityManager->clear();
        $reloaded = $stored->findOneById($invite->getId()->toRfc4122());
        self::assertInstanceOf(Invite::class, $reloaded);
        self::assertSame(InviteStatus::Revoked, $reloaded->getStatus());
        self::assertNotSame('schueler@example.com', $reloaded->getEmail());
        self::assertNull($reloaded->getDisplayName());
        self::assertNull($reloaded->getLearningGroup());
        self::assertSame(hash('sha256', $rawToken), $reloaded->getTokenHash());
    }

    public function testInviteCreationValidatesEmailExistingUserAndPendingInvite(): void
    {
        $client = self::createClient();
        $this->createManager();
        $this->createUser('existing@example.com', 'SicheresPasswort1!');
        $this->login($client, 'manager@example.com', 'Manager!Pass2026');
        $client->followRedirect();

        $crawler = $client->request('GET', '/groups/invites/new');
        $client->submit($crawler->selectButton('Send invitation')->form([
            'invite_create[email]' => 'not-an-email',
            'invite_create[displayName]' => '',
            'invite_create[learningGroup]' => '',
        ]));
        self::assertSelectorTextContains('body', 'Please enter a valid e-mail address.');
        self::assertEmailCount(0);

        $crawler = $client->request('GET', '/groups/invites/new');
        $client->submit($crawler->selectButton('Send invitation')->form([
            'invite_create[email]' => 'existing@example.com',
            'invite_create[displayName]' => '',
            'invite_create[learningGroup]' => '',
        ]));
        self::assertSelectorTextContains('body', 'This e-mail address cannot be invited');
        self::assertEmailCount(0);

        $crawler = $client->request('GET', '/groups/invites/new');
        $client->submit($crawler->selectButton('Send invitation')->form([
            'invite_create[email]' => 'new@example.com',
            'invite_create[displayName]' => '',
            'invite_create[learningGroup]' => '',
        ]));
        self::assertEmailCount(1);

        $crawler = $client->request('GET', '/groups/invites/new');
        $client->submit($crawler->selectButton('Send invitation')->form([
            'invite_create[email]' => 'new@example.com',
            'invite_create[displayName]' => '',
            'invite_create[learningGroup]' => '',
        ]));
        self::assertSelectorTextContains('body', 'This e-mail address cannot be invited');
        self::assertEmailCount(0);
    }

    public function testOtherManagerCannotRevokeOrInviteIntoForeignGroup(): void
    {
        $client = self::createClient();
        $owner = $this->createManager('owner@example.com');
        $group = $this->createGroup($owner, 'Fremde Klasse');
        $invite = $this->createInviteDirectly('schueler@example.com', $owner, $group);
        $this->createManager('manager@example.com');
        $this->login($client, 'manager@example.com', 'Manager!Pass2026');
        $client->followRedirect();

        $client->request('GET', '/groups');
        self::assertSelectorTextNotContains('body', 'schueler@example.com');
        $token = $this->csrfToken($client, 'group_invite_revoke_'.$invite->getId()->toRfc4122());
        $client->request('POST', '/groups/invites/'.$invite->getId()->toRfc4122().'/revoke', ['_token' => $token]);
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', '/groups/invites/new?group='.$group->getId()->toRfc4122());
        self::assertResponseStatusCodeSame(404);

        $this->entityManager()->clear();
        $invites = self::getContainer()->get(InviteRepository::class);
        self::assertInstanceOf(InviteRepository::class, $invites);
        $reloaded = $invites->findOneById($invite->getId()->toRfc4122());
        self::assertInstanceOf(Invite::class, $reloaded);
        self::assertSame(InviteStatus::Pending, $reloaded->getStatus());
    }

    public function testAdminCanRevokeInvite(): void
    {
        $client = self::createClient();
        $owner = $this->createManager('owner@example.com');
        $invite = $this->createInviteDirectly('schueler@example.com', $owner, null);
        $admin = $this->createUser('admin@example.com', 'Admin!Pass2026');
        $admin->addRole(User::ROLE_ADMIN);
        $this->entityManager()->flush();
        $this->login($client, 'admin@example.com', 'Admin!Pass2026');
        $client->followRedirect();

        $client->request('GET', '/groups');
        $token = $this->csrfToken($client, 'group_invite_revoke_'.$invite->getId()->toRfc4122());
        $client->request('POST', '/groups/invites/'.$invite->getId()->toRfc4122().'/revoke', ['_token' => $token]);
        self::assertResponseRedirects('/groups');

        $this->entityManager()->clear();
        $invites = self::getContainer()->get(InviteRepository::class);
        self::assertInstanceOf(InviteRepository::class, $invites);
        $reloaded = $invites->findOneById($invite->getId()->toRfc4122());
        self::assertInstanceOf(Invite::class, $reloaded);
        self::assertSame(InviteStatus::Revoked, $reloaded->getStatus());
    }

    public function testRevokeRequiresValidCsrfToken(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();
        $invite = $this->createInviteDirectly('schueler@example.com', $manager, null);
        $this->login($client, 'manager@example.com', 'Manager!Pass2026');
        $client->followRedirect();
        $client->request('GET', '/groups');

        $client->request('POST', '/groups/invites/'.$invite->getId()->toRfc4122().'/revoke', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);

        $this->entityManager()->clear();
        $invites = self::getContainer()->get(InviteRepository::class);
        self::assertInstanceOf(InviteRepository::class, $invites);
        $reloaded = $invites->findOneById($invite->getId()->toRfc4122());
        self::assertInstanceOf(Invite::class, $reloaded);
        self::assertSame(InviteStatus::Pending, $reloaded->getStatus());
    }

    public function testInvitationCreationIsRateLimited(): void
    {
        $client = self::createClient();
        $this->createManager();
        $this->login($client, 'manager@example.com', 'Manager!Pass2026');
        $client->followRedirect();
        $crawler = $client->request('GET', '/groups/invites/new');
        $token = (string) $crawler->filter('input[name="invite_create[_token]"]')->attr('value');

        for ($attempt = 1; $attempt <= 20; ++$attempt) {
            $client->request('POST', '/groups/invites/new', [
                'invite_create' => [
                    'email' => \sprintf('schueler%d@example.com', $attempt),
                    'displayName' => 'Schüler '.$attempt,
                    'learningGroup' => '',
                    '_token' => $token,
                ],
            ]);
            self::assertResponseRedirects('/groups');
        }

        $client->request('POST', '/groups/invites/new', [
            'invite_create' => [
                'email' => 'too-many@example.com',
                'displayName' => 'Zu viel',
                'learningGroup' => '',
                '_token' => $token,
            ],
        ]);
        self::assertResponseStatusCodeSame(429);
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

    private function createInviteDirectly(string $email, User $manager, ?LearningGroup $group): Invite
    {
        $invite = new Invite($email, $manager, hash('sha256', bin2hex(random_bytes(32))), new \DateTimeImmutable('+7 days'), $group);
        $this->entityManager()->persist($invite);
        $this->entityManager()->flush();

        return $invite;
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    private function csrfToken(KernelBrowser $client, string $tokenId): string
    {
        $request = $client->getRequest();
        $requestStack = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $requestStack);
        $requestStack->push($request);

        try {
            $manager = self::getContainer()->get('security.csrf.token_manager');
            self::assertInstanceOf(CsrfTokenManagerInterface::class, $manager);
            $token = $manager->getToken($tokenId)->getValue();
            $request->getSession()->save();

            return $token;
        } finally {
            $requestStack->pop();
        }
    }
}
