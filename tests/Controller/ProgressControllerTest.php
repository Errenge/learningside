<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Attempt;
use App\Entity\Exercise;
use App\Entity\Lesson;
use App\Entity\Profession;
use App\Entity\Topic;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\Difficulty;
use App\Enum\ExerciseType;
use App\Enum\TopicArea;
use App\Tests\Support\DatabaseWebTestCase;
use Doctrine\ORM\EntityManagerInterface;

final class ProgressControllerTest extends DatabaseWebTestCase
{
    public function testAnonymousIsRedirectedToLogin(): void
    {
        $client = self::createClient();
        $client->request('GET', '/progress');

        self::assertResponseRedirects('/login');

        $client->request('GET', '/login');
        self::assertSelectorNotExists('a[href="/progress"]');
    }

    public function testLoggedInUserSeesOwnProgressByTopic(): void
    {
        $client = self::createClient();
        $em = $this->entityManager();
        $provider = $this->createProvider($em);
        $user = $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $other = $this->createUser('other@example.com', 'SicheresPasswort1!');
        $first = $this->createExercise($provider['topic'], $provider['lesson'], 'exercise-one', 'First question?');
        $second = $this->createExercise($provider['topic'], $provider['lesson'], 'exercise-two', 'Second question?');
        $em->persist(new Attempt($user, $first, [], 50));
        $em->persist(new Attempt($other, $second, [], 100));
        $em->flush();

        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');
        $crawler = $client->request('GET', '/progress');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'My progress');
        self::assertSelectorTextContains('body', 'FIAE / LF5');
        self::assertSelectorTextContains('body', 'Attempted (best 50 / 100)');
        self::assertSelectorTextNotContains('body', 'Passed (100 / 100)');
        self::assertSelectorExists('a[href="/progress"]');
        self::assertStringContainsString('Attempted', (string) $client->getResponse()->getContent());

        $summaryValues = $crawler->filter('section dl dd')->each(static fn ($node): string => trim($node->text()));
        self::assertSame(['2', '1', '0', '2'], $summaryValues);
    }

    public function testPassedExercisesAreHiddenOnProgressPageUnlessRequested(): void
    {
        $client = self::createClient();
        $em = $this->entityManager();
        $provider = $this->createProvider($em);
        $user = $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $passed = $this->createExercise($provider['topic'], $provider['lesson'], 'exercise-passed', 'Passed question?');
        $open = $this->createExercise($provider['topic'], $provider['lesson'], 'exercise-open', 'Open question?');
        $em->persist(new Attempt($user, $passed, [], 100));
        $em->flush();
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');

        $passedPath = '/learn/fachinformatiker-ae/lf-05/lektion/exercises/'.$passed->getSlug();
        $openPath = '/learn/fachinformatiker-ae/lf-05/lektion/exercises/'.$open->getSlug();

        $client->request('GET', '/progress');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a[href="'.$passedPath.'"]');
        self::assertSelectorExists('a[href="'.$openPath.'"]');
        self::assertSelectorTextContains('body', 'Show passed exercises');
        self::assertSelectorTextNotContains('body', 'Passed (100 / 100)');

        $client->request('GET', '/progress?show_passed=1');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="'.$passedPath.'"]');
        self::assertSelectorTextContains('body', 'Passed (100 / 100)');
        self::assertSelectorTextContains('body', 'Hide passed exercises');
    }

    public function testEmptyStateIsShownWithoutExercises(): void
    {
        $client = self::createClient();
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $this->login($client, 'azubi@example.com', 'SicheresPasswort1!');

        $client->request('GET', '/progress');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'No exercises are available yet.');
    }

    /**
     * @return array{topic: Topic, lesson: Lesson}
     */
    private function createProvider(EntityManagerInterface $em): array
    {
        $profession = new Profession('fachinformatiker-ae', 'FIAE');
        $topic = new Topic($profession, TopicArea::School, 'lf-05', 'LF5');
        $lesson = new Lesson($topic, 'lektion', 'Lektion', 'Inhalt.', ContentStatus::Published, ContentSource::Ai);
        $em->persist($profession);
        $em->persist($topic);
        $em->persist($lesson);
        $em->flush();

        return ['topic' => $topic, 'lesson' => $lesson];
    }

    private function createExercise(Topic $topic, Lesson $lesson, string $slug, string $question): Exercise
    {
        $em = $this->entityManager();
        $exercise = new Exercise(
            $topic,
            $slug,
            ExerciseType::McSingle,
            Difficulty::Easy,
            $question,
            'Explanation.',
            ContentStatus::Published,
            ContentSource::Ai,
            $lesson,
        );
        $exercise->addOption('Correct', true, 0);
        $exercise->addOption('Wrong', false, 1);
        $em->persist($exercise);
        $em->flush();

        return $exercise;
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
