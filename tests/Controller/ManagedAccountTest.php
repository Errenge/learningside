<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Dto\ManagedCredentials;
use App\Entity\LearningGroup;
use App\Entity\User;
use App\Enum\LearningGroupKind;
use App\Repository\UserRepository;
use App\Service\ManagedAccountService;
use App\Tests\Support\DatabaseWebTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class ManagedAccountTest extends DatabaseWebTestCase
{
    use MailerAssertionsTrait;

    public function testManagerCreatesManagedAccountAndCredentialsAreShownOnce(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();
        $group = $this->createGroup($manager);
        $groupId = $group->getId()->toRfc4122();
        $this->login($client, 'manager@example.com', 'Manager!Pass2026');
        $client->followRedirect();

        $crawler = $client->request('GET', '/groups/accounts/new?group='.$groupId);
        self::assertResponseIsSuccessful();

        $crawler = $client->submit($crawler->selectButton('Create account')->form([
            'managed_account_create[displayName]' => 'Max Mustermann',
            'managed_account_create[learningGroup]' => $groupId,
        ]));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Account created');
        self::assertSelectorTextContains('body', 'only this once');
        self::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));

        $codes = $crawler->filter('dl code');
        self::assertCount(2, $codes);
        $username = trim($codes->eq(0)->text());
        $password = trim($codes->eq(1)->text());
        self::assertSame('max-mustermann', $username);
        self::assertNotSame('', $password);

        $users = self::getContainer()->get(UserRepository::class);
        self::assertInstanceOf(UserRepository::class, $users);
        $account = $users->findOneByUsername('max-mustermann');
        self::assertInstanceOf(User::class, $account);
        self::assertNull($account->getEmail());
        self::assertTrue($account->isManaged());
        self::assertTrue($account->isPasswordChangeRequired());
        self::assertTrue($account->isActive());
        self::assertNotNull($account->getInitialPasswordShownAt());
        self::assertSame($manager->getId()->toRfc4122(), $account->getManagedBy()?->getId()->toRfc4122());
        self::assertSame($groupId, $account->getLearningGroup()?->getId()->toRfc4122());
        self::assertNotSame($password, $account->getPassword());

        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertInstanceOf(UserPasswordHasherInterface::class, $hasher);
        self::assertTrue($hasher->isPasswordValid($account, $password));
    }

    public function testAccountsWithoutGroupAndUsernameCollision(): void
    {
        $client = self::createClient();
        $this->createManager();
        $this->login($client, 'manager@example.com', 'Manager!Pass2026');
        $client->followRedirect();

        $crawler = $client->request('GET', '/groups/accounts/new');
        self::assertResponseIsSuccessful();
        $crawler = $client->submit($crawler->selectButton('Create account')->form([
            'managed_account_create[displayName]' => 'Anna Schmidt',
            'managed_account_create[learningGroup]' => '',
        ]));
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('anna-schmidt', (string) $client->getResponse()->getContent());

        $crawler = $client->request('GET', '/groups/accounts/new');
        $client->submit($crawler->selectButton('Create account')->form([
            'managed_account_create[displayName]' => 'Anna Schmidt',
            'managed_account_create[learningGroup]' => '',
        ]));

        $users = self::getContainer()->get(UserRepository::class);
        self::assertInstanceOf(UserRepository::class, $users);
        $first = $users->findOneByUsername('anna-schmidt');
        $second = $users->findOneByUsername('anna-schmidt-2');
        self::assertInstanceOf(User::class, $first);
        self::assertInstanceOf(User::class, $second);
        self::assertNull($first->getLearningGroup());
        self::assertNull($second->getLearningGroup());

        $crawler = $client->request('GET', '/groups');
        self::assertSelectorTextContains('body', 'Accounts without group');
        self::assertSelectorTextContains('body', 'Anna Schmidt');
    }

    public function testManagerResetsPasswordAndTogglesAccount(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();
        $group = $this->createGroup($manager);
        $initial = $this->createManagedAccount($manager, $group, 'Max Mustermann');
        $groupId = $group->getId()->toRfc4122();
        $this->login($client, 'manager@example.com', 'Manager!Pass2026');
        $client->followRedirect();

        $crawler = $client->request('GET', '/groups/'.$groupId);
        self::assertResponseIsSuccessful();
        $crawler = $client->submit($crawler->selectButton('Reset password')->form());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'New one-time password');
        $codes = $crawler->filter('dl code');
        self::assertCount(2, $codes);
        $newPassword = trim($codes->eq(1)->text());
        self::assertNotSame($initial->password, $newPassword);

        $users = self::getContainer()->get(UserRepository::class);
        self::assertInstanceOf(UserRepository::class, $users);
        $account = $users->findOneByUsername('max-mustermann');
        self::assertInstanceOf(User::class, $account);
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertInstanceOf(UserPasswordHasherInterface::class, $hasher);
        self::assertFalse($hasher->isPasswordValid($account, $initial->password));
        self::assertTrue($hasher->isPasswordValid($account, $newPassword));
        self::assertTrue($account->isPasswordChangeRequired());

        $crawler = $client->request('GET', '/groups/'.$groupId);
        $client->submit($crawler->selectButton('Deactivate')->form());
        self::assertResponseRedirects('/groups/'.$groupId);
        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('body', 'Account deactivated.');

        $entityManager = $this->entityManager();
        $entityManager->clear();
        $account = $users->findOneByUsername('max-mustermann');
        self::assertInstanceOf(User::class, $account);
        self::assertFalse($account->isActive());

        $client->submit($crawler->selectButton('Activate')->form());
        self::assertResponseRedirects('/groups/'.$groupId);
        $client->followRedirect();
        $entityManager->clear();
        $account = $users->findOneByUsername('max-mustermann');
        self::assertInstanceOf(User::class, $account);
        self::assertTrue($account->isActive());
    }

    public function testArchivedGroupCannotReceiveNewAccounts(): void
    {
        self::createClient();
        $manager = $this->createManager();
        $group = $this->createGroup($manager);
        $group->archive();
        $this->entityManager()->flush();

        $service = self::getContainer()->get(ManagedAccountService::class);
        self::assertInstanceOf(ManagedAccountService::class, $service);

        $this->expectException(\InvalidArgumentException::class);
        $service->create($manager, 'Max Mustermann', $group);
    }

    public function testManagerCanEditDisplayNameAndReassignAccountBetweenGroups(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();
        $groupA = $this->createGroup($manager, 'Klasse A');
        $groupB = $this->createGroup($manager, 'Klasse B');
        $this->createManagedAccount($manager, $groupA, 'Max Mustermann');
        $this->login($client, 'manager@example.com', 'Manager!Pass2026');
        $client->followRedirect();

        $users = self::getContainer()->get(UserRepository::class);
        self::assertInstanceOf(UserRepository::class, $users);
        $account = $users->findOneByUsername('max-mustermann');
        self::assertInstanceOf(User::class, $account);
        $accountId = $account->getId()->toRfc4122();

        $crawler = $client->request('GET', '/groups/accounts/'.$accountId.'/edit');
        self::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('Save')->form([
            'managed_account_edit[displayName]' => 'Maxi Muster',
            'managed_account_edit[learningGroup]' => $groupB->getId()->toRfc4122(),
        ]));
        self::assertResponseRedirects('/groups/'.$groupB->getId()->toRfc4122());
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Maxi Muster');
        self::assertSelectorTextContains('body', 'Account updated.');

        $this->entityManager()->clear();
        $account = $users->findOneByUsername('max-mustermann');
        self::assertInstanceOf(User::class, $account);
        self::assertSame('Maxi Muster', $account->getDisplayName());
        self::assertSame($groupB->getId()->toRfc4122(), $account->getLearningGroup()?->getId()->toRfc4122());

        // Move the account to "no group".
        $crawler = $client->request('GET', '/groups/accounts/'.$accountId.'/edit');
        $client->submit($crawler->selectButton('Save')->form([
            'managed_account_edit[displayName]' => 'Maxi Muster',
            'managed_account_edit[learningGroup]' => '',
        ]));
        self::assertResponseRedirects('/groups');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Accounts without group');
        self::assertSelectorTextContains('body', 'Maxi Muster');

        $this->entityManager()->clear();
        $account = $users->findOneByUsername('max-mustermann');
        self::assertInstanceOf(User::class, $account);
        self::assertNull($account->getLearningGroup());

        // Assign the account without group to group A.
        $crawler = $client->request('GET', '/groups/accounts/'.$accountId.'/edit');
        $client->submit($crawler->selectButton('Save')->form([
            'managed_account_edit[displayName]' => 'Maxi Muster',
            'managed_account_edit[learningGroup]' => $groupA->getId()->toRfc4122(),
        ]));
        self::assertResponseRedirects('/groups/'.$groupA->getId()->toRfc4122());
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Maxi Muster');
    }

    public function testCredentialsCanBeSentByEmail(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();
        $group = $this->createGroup($manager);
        $this->login($client, 'manager@example.com', 'Manager!Pass2026');
        $client->followRedirect();

        $crawler = $client->request('GET', '/groups/accounts/new?group='.$group->getId()->toRfc4122());
        $crawler = $client->submit($crawler->selectButton('Create account')->form([
            'managed_account_create[displayName]' => 'Max Mustermann',
            'managed_account_create[learningGroup]' => $group->getId()->toRfc4122(),
        ]));
        $codes = $crawler->filter('dl code');
        $username = trim($codes->eq(0)->text());
        $password = trim($codes->eq(1)->text());
        self::assertEmailCount(0);

        // Invalid recipient addresses are rejected without sending a mail.
        $crawler = $client->submit($crawler->selectButton('Send e-mail')->form([
            'recipientEmail' => 'not-an-email',
        ]));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Please enter a valid e-mail address.');
        self::assertEmailCount(0);

        $crawler = $client->submit($crawler->selectButton('Send e-mail')->form([
            'recipientEmail' => 'schueler@example.com',
        ]));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Credentials were sent to schueler@example.com.');
        self::assertEmailCount(1);

        $message = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $message);
        self::assertSame('schueler@example.com', $message->getTo()[0]->getAddress());
        $textBody = (string) $message->getTextBody();
        self::assertStringContainsString($username, $textBody);
        self::assertStringContainsString($password, $textBody);
        self::assertStringContainsString('/login', $textBody);

        $users = self::getContainer()->get(UserRepository::class);
        self::assertInstanceOf(UserRepository::class, $users);
        $account = $users->findOneByUsername($username);
        self::assertInstanceOf(User::class, $account);
        self::assertNull($account->getEmail());
    }

    public function testCredentialsEmailRejectsInvalidCsrfAndStalePassword(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();
        $group = $this->createGroup($manager);
        $initial = $this->createManagedAccount($manager, $group, 'Max Mustermann');
        $this->login($client, 'manager@example.com', 'Manager!Pass2026');
        $client->followRedirect();

        $client->request('POST', '/groups/credentials/email', [
            '_token' => 'invalid',
            'accountId' => $initial->accountId,
            'password' => $initial->password,
            'mode' => 'created',
            'recipientEmail' => 'schueler@example.com',
        ]);
        self::assertResponseStatusCodeSame(403);

        $users = self::getContainer()->get(UserRepository::class);
        self::assertInstanceOf(UserRepository::class, $users);
        $account = $users->findOneById($initial->accountId);
        self::assertInstanceOf(User::class, $account);
        $service = self::getContainer()->get(ManagedAccountService::class);
        self::assertInstanceOf(ManagedAccountService::class, $service);
        $service->resetPassword($account);

        $client->request('GET', '/groups');
        $token = $this->csrfToken($client, 'credentials_email');
        $client->request('POST', '/groups/credentials/email', [
            '_token' => $token,
            'accountId' => $initial->accountId,
            'password' => $initial->password,
            'mode' => 'created',
            'recipientEmail' => 'schueler@example.com',
        ]);
        self::assertResponseRedirects('/groups/'.$group->getId()->toRfc4122());
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'These credentials are no longer valid.');
        self::assertEmailCount(0);
    }

    public function testResetCredentialsEmailUsesResetIntro(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();
        $group = $this->createGroup($manager);
        $this->createManagedAccount($manager, $group, 'Max Mustermann');
        $this->login($client, 'manager@example.com', 'Manager!Pass2026');
        $client->followRedirect();

        $crawler = $client->request('GET', '/groups/'.$group->getId()->toRfc4122());
        $crawler = $client->submit($crawler->selectButton('Reset password')->form());
        self::assertSelectorTextContains('h1', 'New one-time password');

        $client->submit($crawler->selectButton('Send e-mail')->form([
            'recipientEmail' => 'schueler@example.com',
        ]));
        self::assertResponseIsSuccessful();
        self::assertEmailCount(1);
        $message = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $message);
        self::assertStringContainsString('Your one-time password for LearningSide has been reset.', (string) $message->getTextBody());
    }

    public function testCredentialsEmailIsRateLimited(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();
        $credentials = $this->createManagedAccount($manager, null, 'Max Mustermann');
        $this->login($client, 'manager@example.com', 'Manager!Pass2026');
        $client->followRedirect();
        $client->request('GET', '/groups');
        $token = $this->csrfToken($client, 'credentials_email');

        for ($attempt = 1; $attempt <= 20; ++$attempt) {
            $client->request('POST', '/groups/credentials/email', [
                '_token' => $token,
                'accountId' => $credentials->accountId,
                'password' => $credentials->password,
                'mode' => 'created',
                'recipientEmail' => 'schueler@example.com',
            ]);
            self::assertResponseIsSuccessful();
        }

        $client->request('POST', '/groups/credentials/email', [
            '_token' => $token,
            'accountId' => $credentials->accountId,
            'password' => $credentials->password,
            'mode' => 'created',
            'recipientEmail' => 'schueler@example.com',
        ]);
        self::assertResponseStatusCodeSame(429);
    }

    public function testAdminEditingForeignGroupAccountKeepsGroupSelected(): void
    {
        $client = self::createClient();
        $manager = $this->createManager('other@example.com');
        $group = $this->createGroup($manager, 'Fremde Klasse');
        $this->createManagedAccount($manager, $group, 'Max Mustermann');
        $admin = $this->createUser('admin@example.com', 'Admin!Pass2026');
        $admin->addRole(User::ROLE_ADMIN);
        $this->entityManager()->flush();
        $this->login($client, 'admin@example.com', 'Admin!Pass2026');
        $client->followRedirect();

        $users = self::getContainer()->get(UserRepository::class);
        self::assertInstanceOf(UserRepository::class, $users);
        $account = $users->findOneByUsername('max-mustermann');
        self::assertInstanceOf(User::class, $account);
        $accountId = $account->getId()->toRfc4122();
        $groupId = $group->getId()->toRfc4122();

        $crawler = $client->request('GET', '/groups/accounts/'.$accountId.'/edit');
        self::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('Save')->form([
            'managed_account_edit[displayName]' => 'Max Muster',
            'managed_account_edit[learningGroup]' => $groupId,
        ]));
        self::assertResponseRedirects('/groups/'.$groupId);

        $this->entityManager()->clear();
        $account = $users->findOneByUsername('max-mustermann');
        self::assertInstanceOf(User::class, $account);
        self::assertSame($groupId, $account->getLearningGroup()?->getId()->toRfc4122());
    }

    public function testManagerCannotManageAccountOfOtherManager(): void
    {
        $client = self::createClient();
        $otherManager = $this->createManager('other@example.com');
        $credentials = $this->createManagedAccount($otherManager, null, 'Fremdes Konto');
        $this->createManager('manager@example.com');
        $this->login($client, 'manager@example.com', 'Manager!Pass2026');
        $client->followRedirect();

        $users = self::getContainer()->get(UserRepository::class);
        self::assertInstanceOf(UserRepository::class, $users);
        $account = $users->findOneByUsername('fremdes-konto');
        self::assertInstanceOf(User::class, $account);
        $accountId = $account->getId()->toRfc4122();

        $client->request('GET', '/groups');
        $resetToken = $this->csrfToken($client, 'managed_account_reset_'.$accountId);
        $toggleToken = $this->csrfToken($client, 'managed_account_toggle_'.$accountId);

        $client->request('POST', '/groups/accounts/'.$accountId.'/reset-password', ['_token' => $resetToken]);
        self::assertResponseStatusCodeSame(403);

        $client->request('POST', '/groups/accounts/'.$accountId.'/toggle-active', ['_token' => $toggleToken]);
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', '/groups/accounts/'.$accountId.'/edit');
        self::assertResponseStatusCodeSame(403);

        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertInstanceOf(UserPasswordHasherInterface::class, $hasher);
        self::assertTrue($hasher->isPasswordValid($account, $credentials->password));
    }

    public function testResetAndToggleRequireValidCsrfToken(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();
        $credentials = $this->createManagedAccount($manager, null, 'Max Mustermann');
        $this->login($client, 'manager@example.com', 'Manager!Pass2026');
        $client->followRedirect();

        $users = self::getContainer()->get(UserRepository::class);
        self::assertInstanceOf(UserRepository::class, $users);
        $account = $users->findOneByUsername('max-mustermann');
        self::assertInstanceOf(User::class, $account);
        $accountId = $account->getId()->toRfc4122();

        $client->request('POST', '/groups/accounts/'.$accountId.'/reset-password', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);

        $client->request('POST', '/groups/accounts/'.$accountId.'/toggle-active', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);

        $this->entityManager()->clear();
        $account = $users->findOneByUsername('max-mustermann');
        self::assertInstanceOf(User::class, $account);
        self::assertTrue($account->isActive());
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertInstanceOf(UserPasswordHasherInterface::class, $hasher);
        self::assertTrue($hasher->isPasswordValid($account, $credentials->password));
    }

    public function testChangePasswordRejectsSameAndMismatchedPasswords(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();
        $credentials = $this->createManagedAccount($manager, null, 'Max Mustermann');

        $this->login($client, $credentials->username, $credentials->password);
        $crawler = $client->request('GET', '/account/password');
        self::assertResponseIsSuccessful();

        $crawler = $client->submit($crawler->selectButton('Save password')->form([
            'change_password[plainPassword][first]' => $credentials->password,
            'change_password[plainPassword][second]' => $credentials->password,
        ]));
        self::assertSelectorTextContains('body', 'The new password must be different from the current password.');

        $client->submit($crawler->selectButton('Save password')->form([
            'change_password[plainPassword][first]' => 'NeuesPasswort2!',
            'change_password[plainPassword][second]' => 'AnderesPasswort3!',
        ]));
        self::assertSelectorTextContains('body', 'The passwords do not match.');
    }

    public function testManagedAccountLoginForcesPasswordChange(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();
        $credentials = $this->createManagedAccount($manager, null, 'Max Mustermann');

        $this->login($client, $credentials->username, $credentials->password);
        self::assertResponseRedirects('/');

        $client->request('GET', '/progress');
        self::assertResponseRedirects('/account/password');

        $crawler = $client->request('GET', '/account/password');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'You must change your one-time password before you can continue.');

        $crawler = $client->submit($crawler->selectButton('Save password')->form([
            'change_password[plainPassword][first]' => 'NeuesPasswort2!',
            'change_password[plainPassword][second]' => 'NeuesPasswort2!',
        ]));
        self::assertResponseRedirects('/');
        $client->followRedirect();
        self::assertResponseIsSuccessful();

        $users = self::getContainer()->get(UserRepository::class);
        self::assertInstanceOf(UserRepository::class, $users);
        $account = $users->findOneByUsername('max-mustermann');
        self::assertInstanceOf(User::class, $account);
        self::assertFalse($account->isPasswordChangeRequired());
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertInstanceOf(UserPasswordHasherInterface::class, $hasher);
        self::assertFalse($hasher->isPasswordValid($account, $credentials->password));
        self::assertTrue($hasher->isPasswordValid($account, 'NeuesPasswort2!'));
    }

    public function testDeactivatedAccountCannotLogIn(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();
        $credentials = $this->createManagedAccount($manager, null, 'Max Mustermann');

        $users = self::getContainer()->get(UserRepository::class);
        self::assertInstanceOf(UserRepository::class, $users);
        $account = $users->findOneByUsername('max-mustermann');
        self::assertInstanceOf(User::class, $account);
        $account->deactivate();
        $this->entityManager()->flush();

        $this->login($client, $credentials->username, $credentials->password);
        $client->followRedirect();
        // Symfony deliberately hides account status errors behind the generic message.
        self::assertSelectorTextContains('body', 'Invalid credentials.');
        self::assertNull($account->getLastLoginAt());
    }

    public function testExistingSessionOfDeactivatedAccountIsTerminated(): void
    {
        $client = self::createClient();
        $manager = $this->createManager();

        $entityManager = $this->entityManager();
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertInstanceOf(UserPasswordHasherInterface::class, $hasher);
        $account = User::createManaged('max-mustermann', 'Max Mustermann', $manager);
        $account->setPasswordHash($hasher->hashPassword($account, 'SicheresPasswort1!'));
        $account->clearPasswordChangeRequirement();
        $entityManager->persist($account);
        $entityManager->flush();

        $this->login($client, 'max-mustermann', 'SicheresPasswort1!');
        $client->followRedirect();
        self::assertResponseIsSuccessful();

        $users = self::getContainer()->get(UserRepository::class);
        self::assertInstanceOf(UserRepository::class, $users);
        $entityManager->clear();
        $storedAccount = $users->findOneByUsername('max-mustermann');
        self::assertInstanceOf(User::class, $storedAccount);
        $storedAccount->deactivate();
        $entityManager->flush();

        $client->request('GET', '/progress');
        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Your account has been deactivated.');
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
        $entityManager = $this->entityManager();
        $group = new LearningGroup($name, LearningGroupKind::School, $manager, '2026');
        $entityManager->persist($group);
        $entityManager->flush();

        return $group;
    }

    private function createManagedAccount(User $manager, ?LearningGroup $group, string $displayName): ManagedCredentials
    {
        $service = self::getContainer()->get(ManagedAccountService::class);
        self::assertInstanceOf(ManagedAccountService::class, $service);

        return $service->create($manager, $displayName, $group);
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
