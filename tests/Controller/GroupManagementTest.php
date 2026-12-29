<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\LearningGroup;
use App\Entity\User;
use App\Enum\LearningGroupKind;
use App\Repository\LearningGroupRepository;
use App\Tests\Support\DatabaseWebTestCase;
use Doctrine\ORM\EntityManagerInterface;

final class GroupManagementTest extends DatabaseWebTestCase
{
    public function testAnonymousVisitorIsRedirectedToLogin(): void
    {
        $client = self::createClient();
        $client->request('GET', '/groups');

        self::assertResponseRedirects('/login');
    }

    public function testPublicUserCannotAccessGroups(): void
    {
        $client = self::createClient();
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');
        $client->followRedirect();

        $client->request('GET', '/groups');

        self::assertResponseStatusCodeSame(403);
    }

    public function testGroupManagerCanCreateEditAndArchiveOwnGroup(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();
        $this->login($client, 'manager@example.com', 'Manager!Pass2026');
        $client->followRedirect();

        $crawler = $client->request('GET', '/groups');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Groups');

        $crawler = $client->request('GET', '/groups/new');
        self::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('Create group')->form([
            'learning_group[name]' => 'FIAE 2026A',
            'learning_group[kind]' => 'school',
            'learning_group[schoolYear]' => '2026',
        ]));

        self::assertResponseRedirects();
        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('h1', 'FIAE 2026A');
        self::assertSelectorTextContains('body', 'Group created.');

        /** @var LearningGroupRepository $groups */
        $groups = self::getContainer()->get(LearningGroupRepository::class);
        $group = $groups->findOneBy(['name' => 'FIAE 2026A']);
        self::assertInstanceOf(LearningGroup::class, $group);
        self::assertTrue($group->getManager()->getId()->equals($manager->getId()));
        $groupId = $group->getId()->toRfc4122();

        $crawler = $client->request('GET', '/groups/'.$groupId.'/edit');
        self::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('Save')->form([
            'learning_group[name]' => 'FIAE 2026B',
            'learning_group[kind]' => 'company',
            'learning_group[schoolYear]' => '',
        ]));
        self::assertResponseRedirects('/groups/'.$groupId);

        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('h1', 'FIAE 2026B');
        self::assertSelectorTextContains('body', 'Company');
        self::assertSelectorTextContains('body', 'Group updated.');

        $client->submit($crawler->selectButton('Archive group')->form());
        self::assertResponseRedirects('/groups/'.$groupId);
        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('body', 'This group is archived.');

        $client->submit($crawler->selectButton('Reactivate group')->form());
        self::assertResponseRedirects('/groups/'.$groupId);
        $client->followRedirect();
        self::assertSelectorTextNotContains('body', 'This group is archived.');
    }

    public function testGroupManagerCannotAccessOtherManagersGroup(): void
    {
        $client = self::createClient();
        $otherManager = $this->createManager('other@example.com');
        $group = $this->createGroup($otherManager);
        $this->createManager();
        $this->login($client, 'manager@example.com', 'Manager!Pass2026');
        $client->followRedirect();

        $client->request('GET', '/groups/'.$group->getId()->toRfc4122());
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', '/groups/'.$group->getId()->toRfc4122().'/edit');
        self::assertResponseStatusCodeSame(403);

        $crawler = $client->request('GET', '/groups');
        self::assertSelectorTextNotContains('body', 'FIAE 2026A');
    }

    public function testAdminCanViewAnyGroup(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();
        $group = $this->createGroup($manager);
        $admin = $this->createUser('admin@example.com', 'Admin!Pass2026');
        $admin->addRole(User::ROLE_ADMIN);
        $this->flush();
        $this->login($client, 'admin@example.com', 'Admin!Pass2026');
        $client->followRedirect();

        $client->request('GET', '/groups/'.$group->getId()->toRfc4122());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'FIAE 2026A');
    }

    private function createManager(string $email = 'manager@example.com'): User
    {
        $user = $this->createUser($email, 'Manager!Pass2026');
        $user->addRole(User::ROLE_GROUP_MANAGER);
        $this->flush();

        return $user;
    }

    private function createGroup(User $manager, string $name = 'FIAE 2026A'): LearningGroup
    {
        $entityManager = $this->entityManager();
        $group = new LearningGroup($name, LearningGroupKind::School, $manager, '2026');
        $entityManager->persist($group);
        $entityManager->flush();

        return $group;
    }

    private function flush(): void
    {
        $this->entityManager()->flush();
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
