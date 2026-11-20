<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Lesson;
use App\Entity\Profession;
use App\Entity\Topic;
use App\Entity\User;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\TopicArea;
use App\Tests\Support\DatabaseWebTestCase;
use Doctrine\ORM\EntityManagerInterface;

final class LearnControllerTest extends DatabaseWebTestCase
{
    private ?Topic $topic = null;

    public function testLearnIndexListsActiveProfessions(): void
    {
        $client = self::createClient();
        $this->createLesson();

        $client->request('GET', '/lernen');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Lernen');
        self::assertSelectorTextContains('body', 'Fachinformatiker/-in für Anwendungsentwicklung');
    }

    public function testProfessionPageListsTopicsByArea(): void
    {
        $client = self::createClient();
        $this->createLesson();

        $client->request('GET', '/lernen/fachinformatiker-ae');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Schule');
        self::assertSelectorTextContains('body', 'LF5 – Software zur Verwaltung von Daten anpassen');
    }

    public function testTopicPageListsOnlyPublishedLessons(): void
    {
        $client = self::createClient();
        $this->createLesson(ContentStatus::Published, 'sichtbare-lektion', 'Sichtbare Lektion');
        $this->createLesson(ContentStatus::Submitted, 'versteckte-lektion', 'Versteckte Lektion');

        $client->request('GET', '/lernen/fachinformatiker-ae/lf-05');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Sichtbare Lektion');
        self::assertStringNotContainsString('Versteckte Lektion', (string) $client->getResponse()->getContent());
    }

    public function testLessonPageRendersMarkdown(): void
    {
        $client = self::createClient();
        $this->createLesson(ContentStatus::Published, 'lektion', 'Lektion', "## Abschnitt\n\n**fett** und `code`");

        $client->request('GET', '/lernen/fachinformatiker-ae/lf-05/lektion');

        self::assertResponseIsSuccessful();

        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('<h2>Abschnitt</h2>', $content);
        self::assertStringContainsString('<strong>fett</strong>', $content);
        self::assertStringContainsString('<code>code</code>', $content);
    }

    public function testRawHtmlInLessonIsEscaped(): void
    {
        $client = self::createClient();
        $this->createLesson(ContentStatus::Published, 'lektion', 'Lektion', '<script>alert(1)</script>');

        $client->request('GET', '/lernen/fachinformatiker-ae/lf-05/lektion');

        self::assertResponseIsSuccessful();

        $content = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsString('<script>alert(1)</script>', $content);
        self::assertStringContainsString('&lt;script&gt;', $content);
    }

    public function testUnpublishedLessonIsNotFoundForAnonymous(): void
    {
        $client = self::createClient();
        $this->createLesson(ContentStatus::Submitted);

        $client->request('GET', '/lernen/fachinformatiker-ae/lf-05/lektion');

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnpublishedLessonIsVisibleForAdmin(): void
    {
        $client = self::createClient();
        $admin = $this->createUser('admin@example.com', 'SicheresPasswort1!');
        $admin->addRole(User::ROLE_ADMIN);
        $this->entityManager()->flush();

        $this->createLesson(ContentStatus::Submitted);

        $this->login($client, 'admin@example.com', 'SicheresPasswort1!');
        $client->request('GET', '/lernen/fachinformatiker-ae/lf-05/lektion');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Nicht veröffentlicht');
    }

    public function testUnknownProfessionReturnsNotFound(): void
    {
        $client = self::createClient();
        $client->request('GET', '/lernen/gibt-es-nicht');

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnknownLessonReturnsNotFound(): void
    {
        $client = self::createClient();
        $this->createLesson();

        $client->request('GET', '/lernen/fachinformatiker-ae/lf-05/gibt-es-nicht');

        self::assertResponseStatusCodeSame(404);
    }

    private function createLesson(
        ContentStatus $status = ContentStatus::Published,
        string $slug = 'lektion',
        string $title = 'Lektion',
        string $body = 'Inhalt der Lektion.',
    ): Lesson {
        $entityManager = $this->entityManager();

        if (null === $this->topic) {
            $profession = new Profession('fachinformatiker-ae', 'Fachinformatiker/-in für Anwendungsentwicklung');
            $profession->setDescription('Testberuf');
            $entityManager->persist($profession);

            $this->topic = new Topic($profession, TopicArea::School, 'lf-05', 'LF5 – Software zur Verwaltung von Daten anpassen');
            $this->topic->setLfNumber(5);
            $entityManager->persist($this->topic);
        }

        $lesson = new Lesson($this->topic, $slug, $title, $body, $status, ContentSource::Ai);
        $entityManager->persist($lesson);
        $entityManager->flush();

        return $lesson;
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
