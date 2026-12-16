<?php

declare(strict_types=1);

namespace App\Tests\Service;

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

    public function testPublishFromInReviewAndFlaggedIsAllowed(): void
    {
        foreach ([ContentStatus::InReview, ContentStatus::Flagged] as $status) {
            $lesson = $this->createLesson($status);
            $this->workflow->publish($lesson, $this->reviewer);

            self::assertSame(ContentStatus::Published, $lesson->getStatus());
        }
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

    private function createLesson(ContentStatus $status): Lesson
    {
        return new Lesson($this->topic, 'lektion', 'Lektion', 'Inhalt', $status, ContentSource::Ai);
    }
}
