<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Tests\Support\DatabaseWebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AccountPasswordTest extends DatabaseWebTestCase
{
    public function testVoluntaryPasswordChangeRequiresCurrentPassword(): void
    {
        $client = self::createClient();
        $this->createUser('azubi@example.com', 'AltesPasswort1!');
        $this->login($client, 'azubi@example.com', 'AltesPasswort1!');
        $client->followRedirect();

        $crawler = $client->request('GET', '/account/password');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Current password');

        $crawler = $client->submit($crawler->selectButton('Save password')->form([
            'change_password[currentPassword]' => 'FalschesPasswort1!',
            'change_password[plainPassword][first]' => 'NeuesPasswort2!',
            'change_password[plainPassword][second]' => 'NeuesPasswort2!',
        ]));
        self::assertSelectorTextContains('body', 'The current password is incorrect.');

        $client->submit($crawler->selectButton('Save password')->form([
            'change_password[currentPassword]' => 'AltesPasswort1!',
            'change_password[plainPassword][first]' => 'NeuesPasswort2!',
            'change_password[plainPassword][second]' => 'NeuesPasswort2!',
        ]));
        self::assertResponseRedirects('/');

        $users = self::getContainer()->get(UserRepository::class);
        self::assertInstanceOf(UserRepository::class, $users);
        $user = $users->findOneByEmail('azubi@example.com');
        self::assertInstanceOf(User::class, $user);
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertInstanceOf(UserPasswordHasherInterface::class, $hasher);
        self::assertTrue($hasher->isPasswordValid($user, 'NeuesPasswort2!'));
    }
}
