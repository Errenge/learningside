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
        self::assertSelectorTextContains('h1', 'Log in');
    }

    public function testUserCanLogInAndLastLoginIsRecorded(): void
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
        self::assertSelectorTextContains('body', 'Invalid credentials');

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

        $crawler = $client->request('GET', '/');
        $client->submit($crawler->filter('form[action="/logout"]')->form());

        self::assertResponseRedirects('/login');

        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Log in');
        self::assertSelectorNotExists('form[action="/logout"]');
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

        self::assertSelectorTextContains('body', 'Too many failed login attempts');
    }

    public function testLoggedInUserIsRedirectedAwayFromLoginPage(): void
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
