<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\DailyFact;
use App\Entity\Lesson;
use App\Entity\Profession;
use App\Entity\Topic;
use App\Entity\User;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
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
}
