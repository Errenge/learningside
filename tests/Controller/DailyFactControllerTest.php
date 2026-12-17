<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\DailyFact;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Tests\Support\DatabaseWebTestCase;
use Doctrine\ORM\EntityManagerInterface;

final class DailyFactControllerTest extends DatabaseWebTestCase
{
    public function testHomeShowsFactOfTheDayWhenPublishedFactExists(): void
    {
        $client = self::createClient();
        $this->createFact('php-1995', 'PHP wurde 1995 von Rasmus Lerdorf veröffentlicht.', ContentStatus::Published);

        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h2', 'Fact of the day');
        self::assertSelectorTextContains('body', 'PHP wurde 1995 von Rasmus Lerdorf veröffentlicht.');
        self::assertSelectorTextContains('body', 'Source: PHP.net');
        self::assertSelectorExists('a[href="/facts"]');
    }

    public function testHomeShowsNoFactForSubmittedFacts(): void
    {
        $client = self::createClient();
        $this->createFact('draft-fact', 'Noch nicht geprüfter Fakt.', ContentStatus::Submitted);

        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Fact of the day', (string) $client->getResponse()->getContent());
        self::assertStringNotContainsString('Noch nicht geprüfter Fakt.', (string) $client->getResponse()->getContent());
    }

    public function testFactsPageListsOnlyPublishedActiveFacts(): void
    {
        $client = self::createClient();
        $this->createFact('visible', 'Sichtbarer Fakt.', ContentStatus::Published);
        $this->createFact('hidden', 'Versteckter Fakt.', ContentStatus::Submitted);
        $this->createFact('inactive', 'Inaktiver Fakt.', ContentStatus::Published, false);

        $client->request('GET', '/facts');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Facts');
        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Sichtbarer Fakt.', $content);
        self::assertStringNotContainsString('Versteckter Fakt.', $content);
        self::assertStringNotContainsString('Inaktiver Fakt.', $content);
    }

    public function testFactOfTheDayIsTranslated(): void
    {
        $client = self::createClient();
        $this->createFact('visible', 'Sichtbarer Fakt.', ContentStatus::Published);

        $client->request('GET', '/locale/de');
        $client->request('GET', '/');

        self::assertSelectorTextContains('h2', 'Fakt des Tages');
    }

    public function testProfessionScopedFactIsShownForDefaultProfession(): void
    {
        $client = self::createClient();

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $profession = new \App\Entity\Profession('fachinformatiker-ae', 'FIAE');
        $entityManager->persist($profession);
        $entityManager->flush();

        $this->createFact('scoped', 'Berufsbezogener Fakt.', ContentStatus::Published, true, $profession);

        $client->request('GET', '/');

        self::assertSelectorTextContains('body', 'Berufsbezogener Fakt.');
    }

    public function testUnsafeSourceUrlIsNotRenderedAsLink(): void
    {
        $client = self::createClient();

        $fact = $this->createFact('unsafe-url', 'Fakt mit unsicherer URL.', ContentStatus::Published);
        $fact->setSourceUrl('javascript:alert(1)');
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->flush();

        $client->request('GET', '/');
        self::assertStringNotContainsString('javascript:alert(1)', (string) $client->getResponse()->getContent());

        $client->request('GET', '/facts');
        self::assertStringNotContainsString('javascript:alert(1)', (string) $client->getResponse()->getContent());
    }

    public function testValidSourceUrlIsRenderedAsExternalLink(): void
    {
        $client = self::createClient();
        $this->createFact('with-url', 'Fakt mit Quelle.', ContentStatus::Published, sourceUrl: 'https://example.com/source');

        $client->request('GET', '/');

        self::assertSelectorExists('a[href="https://example.com/source"][rel="noopener noreferrer"]');
    }

    private function createFact(
        string $key,
        string $text,
        ContentStatus $status,
        bool $active = true,
        ?\App\Entity\Profession $profession = null,
        ?string $sourceUrl = null,
    ): DailyFact {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        $fact = new DailyFact($key, $text, 'PHP.net', ContentSource::Ai, $status);
        $fact->setActive($active);
        $fact->setSourceUrl($sourceUrl);
        $fact->setProfession($profession);
        $entityManager->persist($fact);
        $entityManager->flush();

        return $fact;
    }
}
