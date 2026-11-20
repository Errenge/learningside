<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Tests\Support\DatabaseWebTestCase;

final class SecurityControllerTest extends DatabaseWebTestCase
{
    public function testLoginPageIsAccessible(): void
    {
        $client = self::createClient();
        $client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Anmelden');
    }

    public function testVerifiedUserCanLogInAndLastLoginIsRecorded(): void
    {
        $client = self::createClient();
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');

        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');

        self::assertResponseRedirects('/');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Testnutzer');

        $user = $this->findUser('azubi@example.com');
        self::assertNotNull($user);
        self::assertNotNull($user->getLastLoginAt());
    }

    public function testWrongPasswordShowsError(): void
    {
        $client = self::createClient();
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');

        $this->login($client, 'azubi@example.com', 'FalschesPasswort1!');

        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Zugangsdaten');

        $user = $this->findUser('azubi@example.com');
        self::assertNotNull($user);
        self::assertNull($user->getLastLoginAt());
    }

    public function testUserCanLogOut(): void
    {
        $client = self::createClient();
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');

        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');
        $client->followRedirect();

        $client->request('GET', '/logout');

        self::assertResponseRedirects('/');

        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Anmelden');
    }

    public function testLoginIsThrottledAfterFiveFailedAttempts(): void
    {
        $client = self::createClient();
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');

        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->login($client, 'azubi@example.com', 'FalschesPasswort1!');
        }

        $this->login($client, 'azubi@example.com', 'FalschesPasswort1!');
        $client->followRedirect();

        self::assertSelectorTextContains('body', 'Anmeldeversuche');
    }

    public function testVerifiedUserIsRedirectedAwayFromLoginPage(): void
    {
        $client = self::createClient();
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');

        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');
        $client->followRedirect();

        $client->request('GET', '/login');

        self::assertResponseRedirects('/');
    }

    private function findUser(string $email): ?User
    {
        $users = self::getContainer()->get(UserRepository::class);
        self::assertInstanceOf(UserRepository::class, $users);

        return $users->findOneByEmail($email);
    }
}
