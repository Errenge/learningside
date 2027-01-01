<?php

declare(strict_types=1);

namespace App\Tests\Service;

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
use App\Service\ProgressService;
use App\Tests\Support\DatabaseKernelTestCase;
use Doctrine\ORM\EntityManagerInterface;

final class ProgressServiceTest extends DatabaseKernelTestCase
{
    public function testAggregatesBestScoresAndPassedStatePerUser(): void
    {
        $em = $this->service(EntityManagerInterface::class);
        $provider = $this->createProvider($em);
        $user = $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $other = $this->createUser('other@example.com', 'SicheresPasswort1!');
        $exerciseA = $this->createExercise($provider['topic'], $provider['lesson'], 'exercise-a');
        $exerciseB = $this->createExercise($provider['topic'], $provider['lesson'], 'exercise-b');
        $exerciseC = $this->createExercise($provider['topic'], $provider['lesson'], 'exercise-c');

        $em->persist(new Attempt($user, $exerciseA, [], 50));
        $em->persist(new Attempt($user, $exerciseB, [], 50));
        $em->persist(new Attempt($user, $exerciseB, [], 100));
        $em->persist(new Attempt($other, $exerciseC, [], 100));
        $em->flush();

        $service = $this->service(ProgressService::class);
        $lessonItems = $service->forLesson($user, $provider['lesson']);
        $bySlug = [];

        foreach ($lessonItems as $item) {
            $bySlug[$item->exercise->getSlug()] = $item;
        }

        self::assertCount(3, $lessonItems);
        self::assertSame(1, $bySlug['exercise-a']->attempts);
        self::assertSame(50, $bySlug['exercise-a']->bestScore);
        self::assertFalse($bySlug['exercise-a']->passed);
        self::assertSame(2, $bySlug['exercise-b']->attempts);
        self::assertSame(100, $bySlug['exercise-b']->bestScore);
        self::assertTrue($bySlug['exercise-b']->passed);
        self::assertSame(0, $bySlug['exercise-c']->attempts);
        self::assertSame(0, $bySlug['exercise-c']->bestScore);
        self::assertFalse($bySlug['exercise-c']->passed);

        $overview = $service->overview($user);
        self::assertCount(1, $overview);
        $topicProgress = $overview[0];
        self::assertSame(3, $topicProgress->getTotal());
        self::assertSame(2, $topicProgress->getAttempted());
        self::assertSame(1, $topicProgress->getPassed());
        self::assertSame(2, $topicProgress->getOpen());

        $otherOverview = $service->overview($other);
        self::assertSame(3, $otherOverview[0]->getTotal());
        self::assertSame(1, $otherOverview[0]->getAttempted());
        self::assertSame(1, $otherOverview[0]->getPassed());
        self::assertSame(2, $otherOverview[0]->getOpen());
    }

    public function testOverviewExcludesUnpublishedExercisesAndUnpublishedLessons(): void
    {
        $em = $this->service(EntityManagerInterface::class);
        $provider = $this->createProvider($em);
        $user = $this->createUser('azubi@example.com', 'SicheresPasswort1!');

        $published = $this->createExercise($provider['topic'], $provider['lesson'], 'published');
        $this->createExercise($provider['topic'], $provider['lesson'], 'draft', ContentStatus::Draft);

        $hiddenLesson = new Lesson($provider['topic'], 'hidden-lesson', 'Hidden', 'Inhalt.', ContentStatus::Submitted, ContentSource::Ai);
        $em->persist($hiddenLesson);
        $hiddenExercise = $this->createExercise($provider['topic'], $hiddenLesson, 'hidden-exercise');
        $em->flush();

        $service = $this->service(ProgressService::class);
        $overview = $service->overview($user);

        self::assertCount(1, $overview);
        self::assertCount(1, $overview[0]->exercises);
        self::assertSame($published->getId()->toRfc4122(), $overview[0]->exercises[0]->exercise->getId()->toRfc4122());
        self::assertNotNull($em->find(Exercise::class, $hiddenExercise->getId()));
    }

    public function testOverviewExcludesAttemptsOfMismatchedExerciseType(): void
    {
        $em = $this->service(EntityManagerInterface::class);
        $provider = $this->createProvider($em);
        $user = $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $flashcard = new Exercise(
            $provider['topic'],
            'flashcard',
            ExerciseType::Flashcard,
            Difficulty::Easy,
            'Front?',
            'Back.',
            ContentStatus::Published,
            ContentSource::Ai,
            $provider['lesson'],
        );
        $em->persist($flashcard);
        $em->persist(new Attempt($user, $flashcard, ['selectedOptionIds' => []], 100));
        $em->flush();

        $items = $this->service(ProgressService::class)->forLesson($user, $provider['lesson']);
        self::assertCount(1, $items);
        self::assertSame('flashcard', $items[0]->exercise->getSlug());
        self::assertSame(0, $items[0]->attempts);
        self::assertSame(0, $items[0]->bestScore);
        self::assertFalse($items[0]->passed);
    }

    public function testOverviewExcludesInactiveProfessions(): void
    {
        $em = $this->service(EntityManagerInterface::class);
        $provider = $this->createProvider($em);
        $user = $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $this->createExercise($provider['topic'], $provider['lesson'], 'exercise-a');

        $provider['topic']->getProfession()->setActive(false);
        $em->flush();

        self::assertSame([], $this->service(ProgressService::class)->overview($user));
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

    private function createExercise(
        Topic $topic,
        Lesson $lesson,
        string $slug,
        ContentStatus $status = ContentStatus::Published,
    ): Exercise {
        $em = $this->service(EntityManagerInterface::class);
        $exercise = new Exercise(
            $topic,
            $slug,
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Question?',
            'Explanation.',
            $status,
            ContentSource::Ai,
            $lesson,
        );
        $exercise->addOption('Correct', true, 0);
        $exercise->addOption('Wrong', false, 1);
        $em->persist($exercise);
        $em->flush();

        return $exercise;
    }
}
