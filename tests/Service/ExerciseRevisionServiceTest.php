<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Exercise;
use App\Entity\ExerciseRevision;
use App\Entity\Lesson;
use App\Entity\Profession;
use App\Entity\Topic;
use App\Entity\User;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\Difficulty;
use App\Enum\ExerciseType;
use App\Enum\TopicArea;
use App\Repository\ExerciseRepository;
use App\Repository\ExerciseRevisionRepository;
use App\Service\ContentWorkflow;
use App\Service\ExerciseRevisionService;
use App\Tests\Support\DatabaseKernelTestCase;
use Doctrine\ORM\EntityManagerInterface;

final class ExerciseRevisionServiceTest extends DatabaseKernelTestCase
{
    public function testStagePublishedChangeCreatesBaselineAndPendingRevision(): void
    {
        $exercise = $this->createExercise(ContentStatus::Published);
        $exerciseId = $exercise->getId()->toRfc4122();
        $service = $this->service(ExerciseRevisionService::class);

        $pending = $service->stagePublishedChange(
            $exercise,
            'new-slug',
            ExerciseType::McMultiple,
            Difficulty::Hard,
            'New question?',
            'New explanation.',
            [['text' => 'New A', 'isCorrect' => true], ['text' => 'New B', 'isCorrect' => false]],
            ContentSource::Ai,
        );

        self::assertInstanceOf(ExerciseRevision::class, $pending);
        self::assertSame(2, $pending->getVersionNumber());
        self::assertSame(ContentStatus::Submitted, $pending->getStatus());
        self::assertSame('new-slug', $pending->getSlug());
        self::assertSame('New question?', $pending->getQuestionMarkdown());
        self::assertSame(ContentStatus::Published, $exercise->getStatus());
        self::assertSame('exercise', $exercise->getSlug());
        self::assertSame('Old question?', $exercise->getQuestionMarkdown());

        $this->service(EntityManagerInterface::class)->flush();
        $this->service(EntityManagerInterface::class)->clear();

        $reloaded = $this->service(ExerciseRepository::class)->findOneById($exerciseId);
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame('Old question?', $reloaded->getQuestionMarkdown());

        $history = $this->service(ExerciseRevisionRepository::class)->findHistory($reloaded);
        self::assertCount(2, $history);
        $baseline = $history[1];
        self::assertSame(1, $baseline->getVersionNumber());
        self::assertSame(ContentStatus::Published, $baseline->getStatus());
        self::assertSame('Old question?', $baseline->getQuestionMarkdown());
        self::assertSame(ContentStatus::Submitted, $history[0]->getStatus());
        self::assertSame('New question?', $history[0]->getQuestionMarkdown());
    }

    public function testStagePublishedChangeUpdatesOrCancelsPendingRevisionWithoutDuplicates(): void
    {
        $exercise = $this->createExercise(ContentStatus::Published);
        $service = $this->service(ExerciseRevisionService::class);

        $first = $service->stagePublishedChange(
            $exercise,
            'exercise',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Change 1?',
            'Explanation 1.',
            [['text' => 'Old correct', 'isCorrect' => true], ['text' => 'Old wrong', 'isCorrect' => false]],
            ContentSource::Ai,
        );
        self::assertInstanceOf(ExerciseRevision::class, $first);

        $second = $service->stagePublishedChange(
            $exercise,
            'exercise',
            ExerciseType::McSingle,
            Difficulty::Medium,
            'Change 2?',
            'Explanation 2.',
            [['text' => 'Old wrong', 'isCorrect' => false], ['text' => 'Old correct', 'isCorrect' => true]],
            ContentSource::Ai,
        );
        self::assertInstanceOf(ExerciseRevision::class, $second);
        self::assertSame($first->getId()->toRfc4122(), $second->getId()->toRfc4122());
        self::assertSame(2, $second->getVersionNumber());
        self::assertSame('Change 2?', $second->getQuestionMarkdown());

        $noChange = $service->stagePublishedChange(
            $exercise,
            'exercise',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Old question?',
            'Old explanation.',
            [['text' => 'Old correct', 'isCorrect' => true], ['text' => 'Old wrong', 'isCorrect' => false]],
            ContentSource::Ai,
        );
        self::assertNull($noChange);

        $this->service(EntityManagerInterface::class)->flush();
        self::assertNull($this->service(ExerciseRevisionRepository::class)->findPendingForExercise($exercise));
        self::assertCount(1, $this->service(ExerciseRevisionRepository::class)->findHistory($exercise));
        self::assertSame('Old question?', $exercise->getQuestionMarkdown());
    }

    public function testChangePendingRevisionSlugValidatesAndUpdates(): void
    {
        $exercise = $this->createExercise(ContentStatus::Published);
        $service = $this->service(ExerciseRevisionService::class);
        $pending = $service->stagePublishedChange(
            $exercise,
            'exercise',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Changed?',
            'Changed explanation.',
            [['text' => 'Old correct', 'isCorrect' => true], ['text' => 'Old wrong', 'isCorrect' => false]],
            ContentSource::Ai,
        );
        self::assertInstanceOf(ExerciseRevision::class, $pending);

        $service->changePendingRevisionSlug($pending, 'renamed-task');
        self::assertSame('renamed-task', $pending->getSlug());

        $em = $this->service(EntityManagerInterface::class);
        $other = new Exercise(
            $exercise->getTopic(),
            'taken-slug',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Other?',
            'Other explanation.',
            ContentStatus::Draft,
            ContentSource::Human,
            $exercise->getLesson(),
        );
        $em->persist($other);
        $em->flush();

        try {
            $service->changePendingRevisionSlug($pending, 'taken-slug');
            self::fail('Expected duplicate slug exception.');
        } catch (\InvalidArgumentException) {
            self::assertSame('renamed-task', $pending->getSlug());
        }

        try {
            $service->changePendingRevisionSlug($pending, 'Invalid Slug');
            self::fail('Expected invalid slug exception.');
        } catch (\InvalidArgumentException) {
            self::assertSame('renamed-task', $pending->getSlug());
        }

        $published = null;

        foreach ($this->service(ExerciseRevisionRepository::class)->findHistory($exercise) as $revision) {
            if (ContentStatus::Published === $revision->getStatus()) {
                $published = $revision;
            }
        }

        self::assertInstanceOf(ExerciseRevision::class, $published);

        try {
            $service->changePendingRevisionSlug($published, 'another-slug');
            self::fail('Expected non-pending revision exception.');
        } catch (\InvalidArgumentException) {
            self::assertSame('exercise', $published->getSlug());
        }
    }

    public function testCreateNewExerciseFromRevisionKeepsOriginalAndCreatesSubmittedCopy(): void
    {
        $exercise = $this->createExercise(ContentStatus::Published);
        $actor = $this->createUser('actor@example.com', 'SicheresPasswort1!');
        $service = $this->service(ExerciseRevisionService::class);

        $pending = $service->stagePublishedChange(
            $exercise,
            'exercise',
            ExerciseType::McSingle,
            Difficulty::Medium,
            'Accidentally changed?',
            'Changed explanation.',
            [['text' => 'New correct', 'isCorrect' => true], ['text' => 'New wrong', 'isCorrect' => false]],
            ContentSource::Ai,
        );
        self::assertInstanceOf(ExerciseRevision::class, $pending);

        $newExercise = $service->createNewExerciseFromRevision($pending, 'new-task', $actor);

        self::assertSame('new-task', $newExercise->getSlug());
        self::assertSame(ContentStatus::Submitted, $newExercise->getStatus());
        self::assertSame($actor, $newExercise->getCreatedBy());
        self::assertSame('Accidentally changed?', $newExercise->getQuestionMarkdown());
        self::assertCount(2, $newExercise->getOptions());

        self::assertSame(ContentStatus::Published, $exercise->getStatus());
        self::assertSame('Old question?', $exercise->getQuestionMarkdown());
        self::assertSame(ContentStatus::Archived, $pending->getStatus());
        self::assertStringContainsString('new-task', (string) $pending->getReviewNote());

        $this->service(EntityManagerInterface::class)->flush();
        $this->service(EntityManagerInterface::class)->clear();

        $reloadedNew = $this->service(ExerciseRepository::class)->findOneBy(['slug' => 'new-task']);
        self::assertInstanceOf(Exercise::class, $reloadedNew);
        $initialRevision = $this->service(ExerciseRevisionRepository::class)->findLatestForExercise($reloadedNew);
        self::assertInstanceOf(ExerciseRevision::class, $initialRevision);
        self::assertSame(1, $initialRevision->getVersionNumber());
        self::assertSame(ContentStatus::Submitted, $initialRevision->getStatus());
        self::assertSame('Accidentally changed?', $initialRevision->getQuestionMarkdown());

        $oldExercise = $this->service(ExerciseRepository::class)->findOneById($exercise->getId()->toRfc4122());
        self::assertInstanceOf(Exercise::class, $oldExercise);
        self::assertSame(ContentStatus::Published, $oldExercise->getStatus());
        self::assertSame('Old question?', $oldExercise->getQuestionMarkdown());
        self::assertNull($this->service(ExerciseRevisionRepository::class)->findPendingForExercise($oldExercise));
    }

    public function testStageRevertCreatesPendingRevisionFromOldPublishedVersion(): void
    {
        $exercise = $this->createExercise(ContentStatus::Published);
        $service = $this->service(ExerciseRevisionService::class);
        $workflow = $this->service(ContentWorkflow::class);
        $admin = $this->createUser('admin@example.com', 'SicheresPasswort1!');
        $admin->addRole(User::ROLE_ADMIN);

        $baseline = $service->ensurePublishedRevision($exercise);
        $pendingChange = $service->stagePublishedChange(
            $exercise,
            'renamed',
            ExerciseType::McSingle,
            Difficulty::Hard,
            'New live question?',
            'New live explanation.',
            [['text' => 'Old wrong', 'isCorrect' => false], ['text' => 'Old correct', 'isCorrect' => true]],
            ContentSource::Ai,
        );
        self::assertInstanceOf(ExerciseRevision::class, $pendingChange);
        $workflow->publishExerciseRevision($exercise, $pendingChange, $admin);
        $this->service(EntityManagerInterface::class)->flush();
        self::assertSame('New live question?', $exercise->getQuestionMarkdown());

        $revert = $service->stageRevert($exercise, $baseline);

        self::assertSame(3, $revert->getVersionNumber());
        self::assertSame(ContentStatus::Submitted, $revert->getStatus());
        self::assertSame('exercise', $revert->getSlug());
        self::assertSame('Old question?', $revert->getQuestionMarkdown());
        self::assertSame('New live question?', $exercise->getQuestionMarkdown());

        try {
            $service->stageRevert($exercise, $pendingChange);
            self::fail('Expected current-live revision exception.');
        } catch (\InvalidArgumentException) {
            self::assertSame(ContentStatus::Published, $exercise->getStatus());
        }

        $pendingAfterFailedRevert = $service->findPendingRevision($exercise);
        self::assertInstanceOf(ExerciseRevision::class, $pendingAfterFailedRevert);
        self::assertSame($revert->getId()->toRfc4122(), $pendingAfterFailedRevert->getId()->toRfc4122());

        $archivedRevision = new ExerciseRevision(
            $exercise,
            4,
            'exercise',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Old question?',
            'Old explanation.',
            [
                ['text' => 'Old correct', 'isCorrect' => true, 'sortOrder' => 0],
                ['text' => 'Old wrong', 'isCorrect' => false, 'sortOrder' => 1],
            ],
            ContentSource::Ai,
            ContentStatus::Archived,
        );

        try {
            $service->stageRevert($exercise, $archivedRevision);
            self::fail('Expected non-published revision exception.');
        } catch (\InvalidArgumentException) {
            self::assertSame(ContentStatus::Published, $exercise->getStatus());
        }

        $pendingAfterArchivedRevert = $service->findPendingRevision($exercise);
        self::assertInstanceOf(ExerciseRevision::class, $pendingAfterArchivedRevert);
        self::assertSame($revert->getId()->toRfc4122(), $pendingAfterArchivedRevert->getId()->toRfc4122());
    }

    public function testSlugConflictsAreRejectedWithoutSideEffects(): void
    {
        $exercise = $this->createExercise(ContentStatus::Published);
        $em = $this->service(EntityManagerInterface::class);
        $service = $this->service(ExerciseRevisionService::class);
        $service->ensurePublishedRevision($exercise);
        $em->flush();

        $other = new Exercise(
            $exercise->getTopic(),
            'taken-slug',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Other?',
            'Other explanation.',
            ContentStatus::Submitted,
            ContentSource::Human,
            $exercise->getLesson(),
        );
        $em->persist($other);
        $em->flush();

        try {
            $service->stagePublishedChange(
                $exercise,
                'taken-slug',
                ExerciseType::McSingle,
                Difficulty::Easy,
                'Changed?',
                'Changed explanation.',
                [['text' => 'Old correct', 'isCorrect' => true], ['text' => 'Old wrong', 'isCorrect' => false]],
                ContentSource::Ai,
            );
            self::fail('Expected conflicting slug exception.');
        } catch (\InvalidArgumentException) {
            self::assertNull($this->service(ExerciseRevisionRepository::class)->findPendingForExercise($exercise));
            self::assertCount(1, $this->service(ExerciseRevisionRepository::class)->findHistory($exercise));
        }

        $pending = $service->stagePublishedChange(
            $exercise,
            'free-slug',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Changed?',
            'Changed explanation.',
            [['text' => 'Old correct', 'isCorrect' => true], ['text' => 'Old wrong', 'isCorrect' => false]],
            ContentSource::Ai,
        );
        self::assertInstanceOf(ExerciseRevision::class, $pending);
        $em->flush();

        $otherWithNewSlug = new Exercise(
            $exercise->getTopic(),
            'free-slug',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Third?',
            'Third explanation.',
            ContentStatus::Submitted,
            ContentSource::Human,
            $exercise->getLesson(),
        );
        $em->persist($otherWithNewSlug);
        $em->flush();

        try {
            $service->assertRevisionSlugAvailable($pending);
            self::fail('Expected conflicting slug exception at approval.');
        } catch (\InvalidArgumentException) {
            self::assertSame('free-slug', $pending->getSlug());
            self::assertSame('Old question?', $exercise->getQuestionMarkdown());
        }
    }

    public function testFreetextSampleSolutionSurvivesPublishRevertAndPromote(): void
    {
        $admin = $this->createUser('admin@example.com', 'SicheresPasswort1!');
        $admin->addRole(User::ROLE_ADMIN);
        $exercise = $this->createExercise(ContentStatus::Published, ExerciseType::Freetext, 'Old sample.');
        $exerciseId = $exercise->getId()->toRfc4122();
        $service = $this->service(ExerciseRevisionService::class);
        $workflow = $this->service(ContentWorkflow::class);
        $em = $this->service(EntityManagerInterface::class);

        $pending = $service->stagePublishedChange(
            $exercise,
            'exercise',
            ExerciseType::Freetext,
            Difficulty::Easy,
            'New question?',
            'New explanation.',
            [],
            ContentSource::Ai,
            'New sample.',
        );
        self::assertInstanceOf(ExerciseRevision::class, $pending);
        self::assertSame('New sample.', $pending->getSampleSolutionMarkdown());
        self::assertSame('Old sample.', $exercise->getSampleSolutionMarkdown());
        $em->flush();

        $workflow->publishExerciseRevision($exercise, $pending, $admin);
        $em->flush();
        $em->clear();

        $reloaded = $this->service(ExerciseRepository::class)->findOneById($exerciseId);
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame('New sample.', $reloaded->getSampleSolutionMarkdown());
        self::assertSame(ExerciseType::Freetext, $reloaded->getType());
        $history = $this->service(ExerciseRevisionRepository::class)->findHistory($reloaded);
        self::assertCount(2, $history);
        self::assertSame('New sample.', $history[0]->getSampleSolutionMarkdown());
        self::assertSame('Old sample.', $history[1]->getSampleSolutionMarkdown());

        $versionOne = $this->service(ExerciseRevisionRepository::class)->findOneByExerciseAndVersion($reloaded, 1);
        self::assertInstanceOf(ExerciseRevision::class, $versionOne);
        $reverted = $service->stageRevert($reloaded, $versionOne);
        self::assertSame('Old sample.', $reverted->getSampleSolutionMarkdown());
        $em->flush();

        $copy = $service->createNewExerciseFromRevision($reverted, 'exercise-copy', $admin);
        self::assertSame('Old sample.', $copy->getSampleSolutionMarkdown());
        self::assertSame(ExerciseType::Freetext, $copy->getType());
        self::assertCount(0, $copy->getOptions());
        self::assertSame(ContentStatus::Submitted, $copy->getStatus());
    }

    private function createExercise(
        ContentStatus $status,
        ExerciseType $type = ExerciseType::McSingle,
        ?string $sampleSolutionMarkdown = null,
    ): Exercise {
        $em = $this->service(EntityManagerInterface::class);
        $profession = new Profession('fachinformatiker-ae', 'FIAE');
        $topic = new Topic($profession, TopicArea::School, 'lf-05', 'LF5');
        $lesson = new Lesson($topic, 'lektion', 'Lektion', 'Inhalt.', ContentStatus::Published, ContentSource::Ai);
        $exercise = new Exercise(
            $topic,
            'exercise',
            $type,
            Difficulty::Easy,
            'Old question?',
            'Old explanation.',
            $status,
            ContentSource::Ai,
            $lesson,
        );
        $exercise->setSampleSolutionMarkdown($sampleSolutionMarkdown);

        if (ExerciseType::Freetext !== $type) {
            $exercise->addOption('Old correct', true, 0);
            $exercise->addOption('Old wrong', false, 1);
        }

        $em->persist($profession);
        $em->persist($topic);
        $em->persist($lesson);
        $em->persist($exercise);
        $em->flush();

        return $exercise;
    }
}
