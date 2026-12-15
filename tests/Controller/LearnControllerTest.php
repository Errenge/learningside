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

        $client->request('GET', '/learn');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Learn');
        self::assertSelectorTextContains('body', 'Fachinformatiker/-in für Anwendungsentwicklung');
    }

    public function testProfessionPageListsTopicsByArea(): void
    {
        $client = self::createClient();
        $this->createLesson();

        $client->request('GET', '/learn/fachinformatiker-ae');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'School');
        self::assertSelectorTextContains('body', 'LF5 – Software zur Verwaltung von Daten anpassen');
    }

    public function testTopicPageListsOnlyPublishedLessons(): void
    {
        $client = self::createClient();
        $this->createLesson(ContentStatus::Published, 'visible-lesson', 'Visible Lesson');
        $this->createLesson(ContentStatus::Submitted, 'hidden-lesson', 'Hidden Lesson');

        $client->request('GET', '/learn/fachinformatiker-ae/lf-05');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Visible Lesson');
        self::assertStringNotContainsString('Hidden Lesson', (string) $client->getResponse()->getContent());
    }

    public function testLessonPageRendersMarkdown(): void
    {
        $client = self::createClient();
        $this->createLesson(ContentStatus::Published, 'lektion', 'Lektion', "## Section\n\n**bold** and `code`");

        $client->request('GET', '/learn/fachinformatiker-ae/lf-05/lektion');

        self::assertResponseIsSuccessful();

        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('<h2>Section</h2>', $content);
        self::assertStringContainsString('<strong>bold</strong>', $content);
        self::assertStringContainsString('<code>code</code>', $content);
    }

    public function testRawHtmlInLessonIsEscaped(): void
    {
        $client = self::createClient();
        $this->createLesson(ContentStatus::Published, 'lektion', 'Lektion', '<script>alert(1)</script>');

        $client->request('GET', '/learn/fachinformatiker-ae/lf-05/lektion');

        self::assertResponseIsSuccessful();

        $content = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsString('<script>alert(1)</script>', $content);
        self::assertStringContainsString('&lt;script&gt;', $content);
    }

    public function testUnpublishedLessonIsNotFoundForAnonymous(): void
    {
        $client = self::createClient();
        $this->createLesson(ContentStatus::Submitted);

        $client->request('GET', '/learn/fachinformatiker-ae/lf-05/lektion');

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
        $client->request('GET', '/learn/fachinformatiker-ae/lf-05/lektion');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Not published');
    }

    public function testUnknownProfessionAndLessonReturnNotFound(): void
    {
        $client = self::createClient();
        $this->createLesson();

        $client->request('GET', '/learn/unknown-profession');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/learn/fachinformatiker-ae/lf-05/unknown-lesson');
        self::assertResponseStatusCodeSame(404);
    }

    private function createLesson(
        ContentStatus $status = ContentStatus::Published,
        string $slug = 'lektion',
        string $title = 'Lektion',
        string $body = 'Content of the lesson.',
    ): Lesson {
        $entityManager = $this->entityManager();

        if (null === $this->topic) {
            $profession = new Profession('fachinformatiker-ae', 'Fachinformatiker/-in für Anwendungsentwicklung');
            $profession->setDescription('Test profession');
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
