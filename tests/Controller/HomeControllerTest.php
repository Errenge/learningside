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
        self::assertNull($toggle->attr('aria-pressed'));
        self::assertSame('Toggle light/dark mode', $toggle->attr('aria-label'));
        self::assertSame('Toggle light/dark mode', $toggle->attr('title'));
        self::assertSame('Switch to dark mode', $toggle->attr('data-label-to-dark'));
        self::assertSame('Switch to light mode', $toggle->attr('data-label-to-light'));

        $lightIcon = $toggle->filter('[data-theme-icon="light"]');
        $darkIcon = $toggle->filter('[data-theme-icon="dark"]');
        self::assertCount(1, $lightIcon);
        self::assertCount(1, $darkIcon);
        // Icons are switched purely via CSS: no mismatch before JavaScript runs.
        self::assertSame('h-5 w-5 dark:hidden', trim((string) $lightIcon->attr('class')));
        self::assertSame('hidden h-5 w-5 dark:block', trim((string) $darkIcon->attr('class')));

        $content = (string) $client->getResponse()->getContent();

        // Dark theme classes and pre-paint initialisation are present.
        self::assertStringContainsString('dark:bg-slate-950', $content);
        self::assertStringContainsString("localStorage.getItem('theme')", $content);
    }
}
