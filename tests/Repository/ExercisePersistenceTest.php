<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\Attempt;
use App\Entity\Exercise;
use App\Entity\Lesson;
use App\Entity\Profession;
use App\Entity\Topic;
use App\Entity\User;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\Difficulty;
use App\Enum\ExerciseType;
use App\Enum\TopicArea;
use App\Repository\AttemptRepository;
use App\Repository\ExerciseRepository;
use App\Repository\UserRepository;
use App\Tests\Support\DatabaseKernelTestCase;
use Doctrine\ORM\EntityManagerInterface;

final class ExercisePersistenceTest extends DatabaseKernelTestCase
{
    public function testExerciseOptionsAndAttemptArePersistedAndOrdered(): void
    {
        $entityManager = $this->service(EntityManagerInterface::class);
        $user = $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $topic = $this->createTopic($entityManager);
        $lesson = $this->createLesson($topic, $entityManager);

        $exercise = $this->createExercise($topic, $lesson, ContentStatus::Submitted, 'exercise-main', $entityManager);
        $optionLate = $exercise->addOption('Late option', false, 20);
        $optionFirst = $exercise->addOption('First option', true, 10);
        $exercise->setCreatedBy($user);

        $attempt = new Attempt(
            $user,
            $exercise,
            ['selectedOptionIds' => [$optionFirst->getId()->toRfc4122()]],
            100,
            new \DateTimeImmutable('2026-03-01 12:00:00'),
        );

        $entityManager->persist($attempt);
        $entityManager->flush();
        $entityManager->clear();

        $exercises = $this->service(ExerciseRepository::class);
        $reloaded = $exercises->findOneById($exercise->getId()->toRfc4122());

        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame('Question?', $reloaded->getQuestionMarkdown());
        self::assertSame('Explanation.', $reloaded->getExplanationMarkdown());
        self::assertNotNull($reloaded->getLesson());
        self::assertSame($lesson->getId()->toRfc4122(), $reloaded->getLesson()->getId()->toRfc4122());
        self::assertSame($user->getId()->toRfc4122(), $reloaded->getCreatedBy()?->getId()->toRfc4122());

        $options = array_values($reloaded->getOptions()->toArray());
        self::assertCount(2, $options);
        self::assertSame('First option', $options[0]->getText());
        self::assertTrue($options[0]->isCorrect());
        self::assertSame('Late option', $options[1]->getText());
        self::assertFalse($options[1]->isCorrect());
        self::assertSame(
            [$optionFirst->getId()->toRfc4122(), $optionLate->getId()->toRfc4122()],
            [$options[0]->getId()->toRfc4122(), $options[1]->getId()->toRfc4122()],
        );

        $users = $this->service(UserRepository::class);
        $reloadedUser = $users->findOneByEmail('azubi@example.com');
        self::assertInstanceOf(User::class, $reloadedUser);

        $attempts = $this->service(AttemptRepository::class);
        $attemptsForUser = $attempts->findByUserAndExercise($reloadedUser, $reloaded);
        self::assertCount(1, $attemptsForUser);
        $reloadedAttempt = $attemptsForUser[0];
        self::assertSame($attempt->getId()->toRfc4122(), $reloadedAttempt->getId()->toRfc4122());
        self::assertSame(['selectedOptionIds' => [$optionFirst->getId()->toRfc4122()]], $reloadedAttempt->getAnswer());
        self::assertSame(100, $reloadedAttempt->getScore());
        self::assertTrue($reloadedAttempt->isPassed());
        self::assertSame('2026-03-01 12:00:00', $reloadedAttempt->getCreatedAt()->format('Y-m-d H:i:s'));
    }

    public function testPublishedExerciseQueriesAndFindOneById(): void
    {
        $entityManager = $this->service(EntityManagerInterface::class);
        $topic = $this->createTopic($entityManager);
        $lesson = $this->createLesson($topic, $entityManager);

        $submitted = $this->createExercise($topic, $lesson, ContentStatus::Submitted, 'exercise-submitted', $entityManager);
        $published = $this->createExercise($topic, $lesson, ContentStatus::Published, 'exercise-published', $entityManager);
        $entityManager->flush();
        $entityManager->clear();

        $exercises = $this->service(ExerciseRepository::class);
        $publishedExercises = $exercises->findPublishedByLesson($lesson);

        self::assertCount(1, $publishedExercises);
        self::assertSame($published->getId()->toRfc4122(), $publishedExercises[0]->getId()->toRfc4122());
        self::assertSame($published->getId()->toRfc4122(), $exercises->findOneById($published->getId()->toRfc4122())?->getId()->toRfc4122());
        self::assertSame($submitted->getId()->toRfc4122(), $exercises->findOneById($submitted->getId()->toRfc4122())?->getId()->toRfc4122());
        self::assertNull($exercises->findOneById('not-a-uuid'));
        self::assertNull($exercises->findOneById('00000000-0000-4000-8000-000000000000'));
        self::assertCount(2, $exercises->findAllForAdmin());
        self::assertCount(1, $exercises->findAllForAdmin(ContentStatus::Published));
        self::assertCount(1, $exercises->findPublishedByTopic($topic));
    }

    public function testExerciseWithoutLessonIsAllowed(): void
    {
        $entityManager = $this->service(EntityManagerInterface::class);
        $topic = $this->createTopic($entityManager);
        $exercise = $this->createExercise($topic, null, ContentStatus::Published, 'exercise-topic-only', $entityManager);
        $entityManager->flush();
        $entityManager->clear();

        $reloaded = $this->service(ExerciseRepository::class)->findOneById($exercise->getId()->toRfc4122());

        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertNull($reloaded->getLesson());
        self::assertSame($topic->getId()->toRfc4122(), $reloaded->getTopic()->getId()->toRfc4122());
    }

    private function createTopic(EntityManagerInterface $entityManager): Topic
    {
        $profession = new Profession('fachinformatiker-ae', 'FIAE');
        $topic = new Topic($profession, TopicArea::School, 'lf-05', 'LF5');
        $entityManager->persist($profession);
        $entityManager->persist($topic);
        $entityManager->flush();

        return $topic;
    }

    private function createLesson(Topic $topic, EntityManagerInterface $entityManager): Lesson
    {
        $lesson = new Lesson($topic, 'lektion', 'Lektion', 'Content.', ContentStatus::Published, ContentSource::Ai);
        $entityManager->persist($lesson);
        $entityManager->flush();

        return $lesson;
    }

    private function createExercise(
        Topic $topic,
        ?Lesson $lesson,
        ContentStatus $status,
        string $slug,
        EntityManagerInterface $entityManager,
    ): Exercise {
        $exercise = new Exercise(
            $topic,
            $slug,
            ExerciseType::McSingle,
            Difficulty::Medium,
            'Question?',
            'Explanation.',
            $status,
            ContentSource::Ai,
            $lesson,
        );
        $entityManager->persist($exercise);

        return $exercise;
    }
}
