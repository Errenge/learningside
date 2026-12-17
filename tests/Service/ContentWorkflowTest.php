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

    public function testChangeOfPublishedContentRequiresNewReview(): void
    {
        $lesson = $this->createLesson(ContentStatus::Published);
        $lesson->setReviewedBy($this->reviewer);
        $lesson->setReviewedAt(new \DateTimeImmutable('2026-01-01'));

        $this->workflow->requireReviewAfterChange($lesson);

        self::assertSame(ContentStatus::Submitted, $lesson->getStatus());
        self::assertNull($lesson->getReviewedBy());
        self::assertNull($lesson->getReviewedAt());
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

    public function testChangeOfPublishedFactRequiresNewReview(): void
    {
        $fact = new DailyFact('php-1995', 'Text', 'Source', ContentSource::Ai, ContentStatus::Published);
        $fact->setReviewedBy($this->reviewer);
        $fact->setReviewedAt(new \DateTimeImmutable('2026-01-01'));

        $this->workflow->requireFactReviewAfterChange($fact);

        self::assertSame(ContentStatus::Submitted, $fact->getStatus());
        self::assertNull($fact->getReviewedBy());
        self::assertNull($fact->getReviewedAt());
    }

    private function createLesson(ContentStatus $status): Lesson
    {
        return new Lesson($this->topic, 'lektion', 'Lektion', 'Inhalt', $status, ContentSource::Ai);
    }
}
