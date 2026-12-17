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

    public function testRefererRedirectOnlyAllowsSameOrigin(): void
    {
        $client = self::createClient();

        // Look-alike host must not be accepted.
        $client->request('GET', '/locale/de', [], [], ['HTTP_REFERER' => 'http://localhost.evil.example/']);
        self::assertResponseRedirects('/');

        // Different scheme must not be accepted.
        $client->request('GET', '/locale/de', [], [], ['HTTP_REFERER' => 'https://localhost/learn']);
        self::assertResponseRedirects('/');

        // Same origin keeps only path and query.
        $client->request('GET', '/locale/de', [], [], ['HTTP_REFERER' => 'http://localhost/learn?x=1']);
        self::assertResponseRedirects('/learn?x=1');
    }
}
