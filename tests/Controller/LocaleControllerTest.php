<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Support\DatabaseWebTestCase;

final class LocaleControllerTest extends DatabaseWebTestCase
{
    public function testDefaultLocaleIsEnglish(): void
    {
        $client = self::createClient();
        $client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Log in');
    }

    public function testUserCanSwitchToGerman(): void
    {
        $client = self::createClient();

        $client->request('GET', '/locale/de');
        self::assertResponseRedirects('/');

        $client->request('GET', '/login');
        self::assertSelectorTextContains('h1', 'Anmelden');
        self::assertSelectorTextContains('body', 'Passwort vergessen?');
    }

    public function testUserCanSwitchBackToEnglish(): void
    {
        $client = self::createClient();

        $client->request('GET', '/locale/de');
        $client->request('GET', '/locale/en');

        $client->request('GET', '/login');
        self::assertSelectorTextContains('h1', 'Log in');
    }

    public function testUnsupportedLocaleIsNotFound(): void
    {
        $client = self::createClient();
        $client->request('GET', '/locale/fr');

        self::assertResponseStatusCodeSame(404);
    }
}
