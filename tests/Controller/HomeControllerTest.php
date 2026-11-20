<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HomeControllerTest extends WebTestCase
{
    public function testHomepageIsSuccessful(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'LearningSide');
    }

    public function testThemeToggleIsAvailable(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();

        $toggle = $crawler->filter('button[data-controller="theme"]');
        self::assertCount(1, $toggle);
        self::assertSame('false', $toggle->attr('aria-pressed'));
        self::assertSame('Zum dunklen Design wechseln', $toggle->attr('aria-label'));

        self::assertCount(1, $toggle->filter('[data-theme-icon="light"]'));
        self::assertCount(1, $toggle->filter('[data-theme-icon="dark"]'));

        $content = (string) $client->getResponse()->getContent();

        // Dark-Theme-Klassen und Initialisierung vor dem ersten Paint vorhanden.
        self::assertStringContainsString('dark:bg-slate-950', $content);
        self::assertStringContainsString("localStorage.getItem('theme')", $content);
    }
}
