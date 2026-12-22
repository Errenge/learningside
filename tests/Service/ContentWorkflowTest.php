<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\DailyFact;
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
use App\Exception\InvalidContentTransitionException;
use App\Service\ContentWorkflow;
use PHPUnit\Framework\TestCase;

final class ContentWorkflowTest extends TestCase
{
    private ContentWorkflow $workflow;
    private Topic $topic;
    private User $reviewer;

    protected function setUp(): void
    {
        $this->workflow = new ContentWorkflow();

        $profession = new Profession('fachinformatiker-ae', 'FIAE');
        $this->topic = new Topic($profession, TopicArea::School, 'lf-05', 'LF5');

        $this->reviewer = new User('admin@example.com', 'Admin');
        $this->reviewer->addRole(User::ROLE_ADMIN);
    }

    public function testPublishFromSubmittedRecordsReviewer(): void
    {
        $lesson = $this->createLesson(ContentStatus::Submitted);

        $this->workflow->publish($lesson, $this->reviewer);

        self::assertSame(ContentStatus::Published, $lesson->getStatus());
        self::assertSame($this->reviewer, $lesson->getReviewedBy());
        self::assertNotNull($lesson->getReviewedAt());
    }

    public function testPublishFromInReviewIsAllowed(): void
    {
        $lesson = $this->createLesson(ContentStatus::InReview);
        $this->workflow->publish($lesson, $this->reviewer);

        self::assertSame(ContentStatus::Published, $lesson->getStatus());
    }

    public function testPublishFromFlaggedIsRejected(): void
    {
        $lesson = $this->createLesson(ContentStatus::Flagged);

        $this->expectException(InvalidContentTransitionException::class);

        $this->workflow->publish($lesson, $this->reviewer);
    }

    public function testPublishFromDraftOrAlreadyPublishedIsRejected(): void
    {
        foreach ([ContentStatus::Draft, ContentStatus::Published] as $status) {
            $lesson = $this->createLesson($status);

            try {
                $this->workflow->publish($lesson, $this->reviewer);
                self::fail('Expected InvalidContentTransitionException for status '.$status->value);
            } catch (InvalidContentTransitionException) {
                self::assertSame($status, $lesson->getStatus());
            }
        }
    }

    public function testPublishClearsPreviousReviewNote(): void
    {
        $lesson = $this->createLesson(ContentStatus::Submitted);
        $lesson->setReviewNote('Old note');

        $this->workflow->publish($lesson, $this->reviewer);

        self::assertNull($lesson->getReviewNote());
    }

    public function testChangeOfPublishedContentRequiresNewReview(): void
    {
        $lesson = $this->createLesson(ContentStatus::Published);
        $lesson->setReviewedBy($this->reviewer);
        $lesson->setReviewedAt(new \DateTimeImmutable('2026-01-01'));
        $lesson->setReviewNote('Old note');

        $this->workflow->requireReviewAfterChange($lesson);

        self::assertSame(ContentStatus::Submitted, $lesson->getStatus());
        self::assertNull($lesson->getReviewedBy());
        self::assertNull($lesson->getReviewedAt());
        self::assertNull($lesson->getReviewNote());
    }

    public function testChangeOfUnpublishedContentKeepsStatus(): void
    {
        $lesson = $this->createLesson(ContentStatus::Submitted);

        $this->workflow->requireReviewAfterChange($lesson);

        self::assertSame(ContentStatus::Submitted, $lesson->getStatus());
    }

    public function testSubmitForReviewFromDraft(): void
    {
        $lesson = $this->createLesson(ContentStatus::Draft);

        $this->workflow->submitForReview($lesson);

        self::assertSame(ContentStatus::Submitted, $lesson->getStatus());
    }

    public function testSubmitForReviewFromPublishedIsRejected(): void
    {
        $lesson = $this->createLesson(ContentStatus::Published);

        $this->expectException(InvalidContentTransitionException::class);

        $this->workflow->submitForReview($lesson);
    }

    public function testSubmitForReviewClearsOldReviewData(): void
    {
        $lesson = $this->createLesson(ContentStatus::Draft);
        $lesson->setReviewedBy($this->reviewer);
        $lesson->setReviewedAt(new \DateTimeImmutable('2026-01-01'));
        $lesson->setReviewNote('Old note');

        $this->workflow->submitForReview($lesson);

        self::assertSame(ContentStatus::Submitted, $lesson->getStatus());
        self::assertNull($lesson->getReviewedBy());
        self::assertNull($lesson->getReviewedAt());
        self::assertNull($lesson->getReviewNote());
    }

    public function testRejectFromSubmittedRecordsReviewerAndReason(): void
    {
        $lesson = $this->createLesson(ContentStatus::Submitted);

        $this->workflow->reject($lesson, $this->reviewer, '  Needs more examples.  ');

        self::assertSame(ContentStatus::Rejected, $lesson->getStatus());
        self::assertSame($this->reviewer, $lesson->getReviewedBy());
        self::assertNotNull($lesson->getReviewedAt());
        self::assertSame('Needs more examples.', $lesson->getReviewNote());
    }

    public function testRejectFromInReviewIsAllowed(): void
    {
        $lesson = $this->createLesson(ContentStatus::InReview);

        $this->workflow->reject($lesson, $this->reviewer, 'Not accurate.');

        self::assertSame(ContentStatus::Rejected, $lesson->getStatus());
    }

    public function testRejectFromDraftOrPublishedIsRejected(): void
    {
        foreach ([ContentStatus::Draft, ContentStatus::Published] as $status) {
            $lesson = $this->createLesson($status);

            try {
                $this->workflow->reject($lesson, $this->reviewer, 'Reason.');
                self::fail('Expected InvalidContentTransitionException for status '.$status->value);
            } catch (InvalidContentTransitionException) {
                self::assertSame($status, $lesson->getStatus());
            }
        }
    }

    public function testRejectRequiresReason(): void
    {
        $lesson = $this->createLesson(ContentStatus::Submitted);

        $this->expectException(\InvalidArgumentException::class);

        $this->workflow->reject($lesson, $this->reviewer, '   ');
    }

    public function testRejectRejectsTooLongReason(): void
    {
        $lesson = $this->createLesson(ContentStatus::Submitted);

        $this->expectException(\InvalidArgumentException::class);

        $this->workflow->reject($lesson, $this->reviewer, str_repeat('a', 501));
    }

    public function testPublishExerciseFromSubmittedRecordsReviewerAndClearsNote(): void
    {
        $exercise = $this->createExercise(ContentStatus::Submitted);
        $exercise->setReviewNote('Old note');

        $this->workflow->publishExercise($exercise, $this->reviewer);

        self::assertSame(ContentStatus::Published, $exercise->getStatus());
        self::assertSame($this->reviewer, $exercise->getReviewedBy());
        self::assertNotNull($exercise->getReviewedAt());
        self::assertNull($exercise->getReviewNote());
    }

    public function testPublishExerciseFromInReviewIsAllowed(): void
    {
        $exercise = $this->createExercise(ContentStatus::InReview);

        $this->workflow->publishExercise($exercise, $this->reviewer);

        self::assertSame(ContentStatus::Published, $exercise->getStatus());
    }

    public function testPublishExerciseFromDraftOrPublishedIsRejected(): void
    {
        foreach ([ContentStatus::Draft, ContentStatus::Published] as $status) {
            $exercise = $this->createExercise($status);

            try {
                $this->workflow->publishExercise($exercise, $this->reviewer);
                self::fail('Expected InvalidContentTransitionException for status '.$status->value);
            } catch (InvalidContentTransitionException) {
                self::assertSame($status, $exercise->getStatus());
            }
        }
    }

    public function testSubmitExerciseForReviewFromDraftClearsOldReviewData(): void
    {
        $exercise = $this->createExercise(ContentStatus::Draft);
        $exercise->setReviewedBy($this->reviewer);
        $exercise->setReviewedAt(new \DateTimeImmutable('2026-01-01'));
        $exercise->setReviewNote('Old note');

        $this->workflow->submitExerciseForReview($exercise);

        self::assertSame(ContentStatus::Submitted, $exercise->getStatus());
        self::assertNull($exercise->getReviewedBy());
        self::assertNull($exercise->getReviewedAt());
        self::assertNull($exercise->getReviewNote());
    }

    public function testSubmitExerciseForReviewFromSubmittedIsRejected(): void
    {
        $exercise = $this->createExercise(ContentStatus::Submitted);

        $this->expectException(InvalidContentTransitionException::class);

        $this->workflow->submitExerciseForReview($exercise);
    }

    public function testChangeOfPublishedExerciseRequiresNewReview(): void
    {
        $exercise = $this->createExercise(ContentStatus::Published);
        $exercise->setReviewedBy($this->reviewer);
        $exercise->setReviewedAt(new \DateTimeImmutable('2026-01-01'));
        $exercise->setReviewNote('Old note');

        $this->workflow->requireExerciseReviewAfterChange($exercise);

        self::assertSame(ContentStatus::Submitted, $exercise->getStatus());
        self::assertNull($exercise->getReviewedBy());
        self::assertNull($exercise->getReviewedAt());
        self::assertNull($exercise->getReviewNote());
    }

    public function testChangeOfUnpublishedExerciseKeepsStatus(): void
    {
        $exercise = $this->createExercise(ContentStatus::Draft);

        $this->workflow->requireExerciseReviewAfterChange($exercise);

        self::assertSame(ContentStatus::Draft, $exercise->getStatus());
    }

    public function testRejectExerciseRecordsReviewerAndReason(): void
    {
        $exercise = $this->createExercise(ContentStatus::Submitted);

        $this->workflow->rejectExercise($exercise, $this->reviewer, '  Needs a clearer question.  ');

        self::assertSame(ContentStatus::Rejected, $exercise->getStatus());
        self::assertSame($this->reviewer, $exercise->getReviewedBy());
        self::assertNotNull($exercise->getReviewedAt());
        self::assertSame('Needs a clearer question.', $exercise->getReviewNote());
    }

    public function testRejectExerciseFromPublishedIsRejected(): void
    {
        $exercise = $this->createExercise(ContentStatus::Published);

        $this->expectException(InvalidContentTransitionException::class);

        $this->workflow->rejectExercise($exercise, $this->reviewer, 'Reason.');
    }

    public function testRejectExerciseRequiresReason(): void
    {
        $exercise = $this->createExercise(ContentStatus::Submitted);

        $this->expectException(\InvalidArgumentException::class);

        $this->workflow->rejectExercise($exercise, $this->reviewer, '');
    }

    public function testRejectExerciseRejectsTooLongReason(): void
    {
        $exercise = $this->createExercise(ContentStatus::Submitted);

        $this->expectException(\InvalidArgumentException::class);

        $this->workflow->rejectExercise($exercise, $this->reviewer, str_repeat('a', 501));
    }

    public function testPublishExerciseRevisionAppliesPendingContentToPublishedExercise(): void
    {
        $exercise = $this->createExercise(ContentStatus::Published);
        $exercise->addOption('Old correct', true, 0);
        $exercise->addOption('Old wrong', false, 1);
        $revision = $this->createExerciseRevision($exercise, ContentStatus::Submitted, 2, 'exercise-renamed');
        $revision->updateSnapshot(
            'exercise-renamed',
            ExerciseType::McMultiple,
            Difficulty::Hard,
            'New question?',
            'New explanation.',
            [
                ['text' => 'New correct A', 'isCorrect' => true, 'sortOrder' => 0],
                ['text' => 'New correct B', 'isCorrect' => true, 'sortOrder' => 1],
            ],
            ContentSource::Human,
        );

        $this->workflow->publishExerciseRevision($exercise, $revision, $this->reviewer);

        self::assertSame(ContentStatus::Published, $exercise->getStatus());
        self::assertSame('exercise-renamed', $exercise->getSlug());
        self::assertSame(ExerciseType::McMultiple, $exercise->getType());
        self::assertSame(Difficulty::Hard, $exercise->getDifficulty());
        self::assertSame('New question?', $exercise->getQuestionMarkdown());
        self::assertSame('New explanation.', $exercise->getExplanationMarkdown());
        self::assertSame(ContentSource::Human, $exercise->getSource());
        self::assertSame($this->reviewer, $exercise->getReviewedBy());
        self::assertNotNull($exercise->getReviewedAt());
        self::assertNull($exercise->getReviewNote());

        $options = array_values($exercise->getOptions()->toArray());
        self::assertCount(2, $options);
        self::assertSame('New correct A', $options[0]->getText());
        self::assertTrue($options[0]->isCorrect());
        self::assertSame('New correct B', $options[1]->getText());
        self::assertTrue($options[1]->isCorrect());

        self::assertSame(ContentStatus::Published, $revision->getStatus());
        self::assertSame($this->reviewer, $revision->getReviewedBy());
        self::assertNotNull($revision->getReviewedAt());
        self::assertNull($revision->getReviewNote());
    }

    public function testPublishExerciseRevisionPublishesSubmittedExerciseAndRevision(): void
    {
        $exercise = $this->createExercise(ContentStatus::Submitted);
        $revision = $this->createExerciseRevision($exercise, ContentStatus::Submitted, 1);

        $this->workflow->publishExerciseRevision($exercise, $revision, $this->reviewer);

        self::assertSame(ContentStatus::Published, $exercise->getStatus());
        self::assertSame($this->reviewer, $exercise->getReviewedBy());
        self::assertSame(ContentStatus::Published, $revision->getStatus());
        self::assertSame($this->reviewer, $revision->getReviewedBy());
    }

    public function testPublishExerciseRevisionRejectsNonPendingRevision(): void
    {
        $exercise = $this->createExercise(ContentStatus::Submitted);
        $revision = $this->createExerciseRevision($exercise, ContentStatus::Draft, 1);

        $this->expectException(InvalidContentTransitionException::class);

        $this->workflow->publishExerciseRevision($exercise, $revision, $this->reviewer);
    }

    public function testPublishExerciseRevisionRejectsForeignExercise(): void
    {
        $exercise = $this->createExercise(ContentStatus::Submitted);
        $otherExercise = new Exercise(
            $this->topic,
            'other',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Question?',
            'Explanation.',
            ContentStatus::Submitted,
            ContentSource::Ai,
        );
        $revision = $this->createExerciseRevision($otherExercise, ContentStatus::Submitted, 1);

        $this->expectException(\InvalidArgumentException::class);

        $this->workflow->publishExerciseRevision($exercise, $revision, $this->reviewer);
    }

    public function testRejectExerciseRevisionOnPublishedExerciseKeepsLiveVersion(): void
    {
        $exercise = $this->createExercise(ContentStatus::Published);
        $exercise->setReviewedBy($this->reviewer);
        $exercise->setReviewedAt(new \DateTimeImmutable('2026-01-01'));
        $exercise->setReviewNote('Old note');
        $revision = $this->createExerciseRevision($exercise, ContentStatus::Submitted, 2);

        $this->workflow->rejectExerciseRevision($exercise, $revision, $this->reviewer, '  Not accurate.  ');

        self::assertSame(ContentStatus::Published, $exercise->getStatus());
        self::assertSame($this->reviewer, $exercise->getReviewedBy());
        self::assertSame('2026-01-01', $exercise->getReviewedAt()?->format('Y-m-d'));
        self::assertSame('Old note', $exercise->getReviewNote());
        self::assertSame('Question?', $exercise->getQuestionMarkdown());

        self::assertSame(ContentStatus::Rejected, $revision->getStatus());
        self::assertSame($this->reviewer, $revision->getReviewedBy());
        self::assertSame('Not accurate.', $revision->getReviewNote());
    }

    public function testRejectExerciseRevisionOnSubmittedExerciseRejectsBoth(): void
    {
        $exercise = $this->createExercise(ContentStatus::Submitted);
        $revision = $this->createExerciseRevision($exercise, ContentStatus::Submitted, 1);

        $this->workflow->rejectExerciseRevision($exercise, $revision, $this->reviewer, 'Needs work.');

        self::assertSame(ContentStatus::Rejected, $exercise->getStatus());
        self::assertSame('Needs work.', $exercise->getReviewNote());
        self::assertSame(ContentStatus::Rejected, $revision->getStatus());
        self::assertSame('Needs work.', $revision->getReviewNote());
    }

    public function testRejectExerciseRevisionRequiresReason(): void
    {
        $exercise = $this->createExercise(ContentStatus::Published);
        $revision = $this->createExerciseRevision($exercise, ContentStatus::Submitted, 2);

        $this->expectException(\InvalidArgumentException::class);

        $this->workflow->rejectExerciseRevision($exercise, $revision, $this->reviewer, '');
    }

    public function testRejectExerciseRevisionRejectsForeignExercise(): void
    {
        $exercise = $this->createExercise(ContentStatus::Published);
        $other = new Exercise(
            $this->topic,
            'other',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Question?',
            'Explanation.',
            ContentStatus::Submitted,
            ContentSource::Ai,
        );
        $revision = $this->createExerciseRevision($other, ContentStatus::Submitted, 1);

        $this->expectException(\InvalidArgumentException::class);

        $this->workflow->rejectExerciseRevision($exercise, $revision, $this->reviewer, 'Reason.');
    }

    public function testRejectExerciseRevisionRejectsNonPendingRevision(): void
    {
        $exercise = $this->createExercise(ContentStatus::Published);
        $revision = $this->createExerciseRevision($exercise, ContentStatus::Published, 1);

        $this->expectException(InvalidContentTransitionException::class);

        $this->workflow->rejectExerciseRevision($exercise, $revision, $this->reviewer, 'Reason.');
    }

    public function testPublishFactRecordsReviewer(): void
    {
        $fact = new DailyFact('php-1995', 'Text', 'Source', ContentSource::Ai, ContentStatus::Submitted);
        $this->workflow->publishFact($fact, $this->reviewer);

        self::assertSame(ContentStatus::Published, $fact->getStatus());
        self::assertSame($this->reviewer, $fact->getReviewedBy());
        self::assertNotNull($fact->getReviewedAt());
    }

    public function testPublishFactFromDraftIsRejected(): void
    {
        $fact = new DailyFact('php-1995', 'Text', 'Source', ContentSource::Ai, ContentStatus::Draft);

        $this->expectException(InvalidContentTransitionException::class);

        $this->workflow->publishFact($fact, $this->reviewer);
    }

    public function testSubmitFactForReviewFromDraft(): void
    {
        $fact = new DailyFact('php-1995', 'Text', 'Source', ContentSource::Ai, ContentStatus::Draft);
        $fact->setReviewedBy($this->reviewer);
        $fact->setReviewedAt(new \DateTimeImmutable('2026-01-01'));
        $fact->setReviewNote('Old note');

        $this->workflow->submitFactForReview($fact);

        self::assertSame(ContentStatus::Submitted, $fact->getStatus());
        self::assertNull($fact->getReviewedBy());
        self::assertNull($fact->getReviewedAt());
        self::assertNull($fact->getReviewNote());
    }

    public function testSubmitFactForReviewFromSubmittedIsRejected(): void
    {
        $fact = new DailyFact('php-1995', 'Text', 'Source', ContentSource::Ai, ContentStatus::Submitted);

        $this->expectException(InvalidContentTransitionException::class);

        $this->workflow->submitFactForReview($fact);
    }

    public function testChangeOfPublishedFactRequiresNewReview(): void
    {
        $fact = new DailyFact('php-1995', 'Text', 'Source', ContentSource::Ai, ContentStatus::Published);
        $fact->setReviewedBy($this->reviewer);
        $fact->setReviewedAt(new \DateTimeImmutable('2026-01-01'));
        $fact->setReviewNote('Old note');

        $this->workflow->requireFactReviewAfterChange($fact);

        self::assertSame(ContentStatus::Submitted, $fact->getStatus());
        self::assertNull($fact->getReviewedBy());
        self::assertNull($fact->getReviewedAt());
        self::assertNull($fact->getReviewNote());
    }

    public function testPublishFactClearsReviewNote(): void
    {
        $fact = new DailyFact('php-1995', 'Text', 'Source', ContentSource::Ai, ContentStatus::Submitted);
        $fact->setReviewNote('Old note');

        $this->workflow->publishFact($fact, $this->reviewer);

        self::assertNull($fact->getReviewNote());
    }

    public function testRejectFactRecordsReviewerAndReason(): void
    {
        $fact = new DailyFact('php-1995', 'Text', 'Source', ContentSource::Ai, ContentStatus::Submitted);

        $this->workflow->rejectFact($fact, $this->reviewer, 'Outdated source.');

        self::assertSame(ContentStatus::Rejected, $fact->getStatus());
        self::assertSame($this->reviewer, $fact->getReviewedBy());
        self::assertNotNull($fact->getReviewedAt());
        self::assertSame('Outdated source.', $fact->getReviewNote());
    }

    public function testRejectFactFromPublishedIsRejected(): void
    {
        $fact = new DailyFact('php-1995', 'Text', 'Source', ContentSource::Ai, ContentStatus::Published);

        $this->expectException(InvalidContentTransitionException::class);

        $this->workflow->rejectFact($fact, $this->reviewer, 'Reason.');
    }

    public function testRejectFactRequiresReason(): void
    {
        $fact = new DailyFact('php-1995', 'Text', 'Source', ContentSource::Ai, ContentStatus::Submitted);

        $this->expectException(\InvalidArgumentException::class);

        $this->workflow->rejectFact($fact, $this->reviewer, '');
    }

    private function createLesson(ContentStatus $status): Lesson
    {
        return new Lesson($this->topic, 'lektion', 'Lektion', 'Inhalt', $status, ContentSource::Ai);
    }

    private function createExercise(ContentStatus $status): Exercise
    {
        return new Exercise(
            $this->topic,
            'exercise',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Question?',
            'Explanation.',
            $status,
            ContentSource::Ai,
        );
    }

    private function createExerciseRevision(
        Exercise $exercise,
        ContentStatus $status,
        int $versionNumber,
        string $slug = 'exercise',
    ): ExerciseRevision {
        return new ExerciseRevision(
            $exercise,
            $versionNumber,
            $slug,
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Question?',
            'Explanation.',
            [
                ['text' => 'Correct', 'isCorrect' => true, 'sortOrder' => 0],
                ['text' => 'Wrong', 'isCorrect' => false, 'sortOrder' => 1],
            ],
            ContentSource::Ai,
            $status,
        );
    }
}
