<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Tests\Support\AdminWebTestCase;

final class AdminAccessTest extends AdminWebTestCase
{
    public function testAnonymousIsRedirectedToLogin(): void
    {
        $client = self::createClient();
        $client->request('GET', '/admin');

        self::assertResponseRedirects('/login');
    }

    public function testRegularUserGetsForbiddenAndSeesNoAdminLink(): void
    {
        $client = self::createClient();
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');
        $client->followRedirect();

        $client->request('GET', '/');
        self::assertSelectorNotExists('a[href="/admin"]');

        $client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', '/admin/lessons');
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', '/admin/exercises');
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', '/admin/exercises/new');
        self::assertResponseStatusCodeSame(403);
    }

    public function testModeratorSeesDashboardAndAllAdminSections(): void
    {
        $client = self::createClient();
        $this->createStaff(User::ROLE_MODERATOR);
        $this->login($client, 'staff@example.com', 'SicheresPasswort1!');
        $client->followRedirect();

        $client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Admin dashboard');
        self::assertSelectorExists('a[href="/admin"]');

        foreach (['/admin/professions', '/admin/topics', '/admin/lessons', '/admin/exercises', '/admin/facts'] as $path) {
            $client->request('GET', $path);
            self::assertResponseIsSuccessful($path);
        }
    }

    public function testAdminInheritsModeratorAccess(): void
    {
        $client = self::createClient();
        $this->createStaff(User::ROLE_ADMIN, 'admin@example.com');
        $this->login($client, 'admin@example.com', 'SicheresPasswort1!');

        $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
    }
}
