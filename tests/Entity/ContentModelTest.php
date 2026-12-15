<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Lesson;
use App\Entity\Profession;
use App\Entity\Topic;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\TopicArea;
use PHPUnit\Framework\TestCase;

final class ContentModelTest extends TestCase
{
    public function testOnlyPublishedContentIsPubliclyVisible(): void
    {
        self::assertTrue(ContentStatus::Published->isPubliclyVisible());

        foreach ([
            ContentStatus::Draft,
            ContentStatus::Submitted,
            ContentStatus::Rejected,
            ContentStatus::Flagged,
            ContentStatus::InReview,
            ContentStatus::Archived,
        ] as $status) {
            self::assertFalse($status->isPubliclyVisible(), $status->value.' must not be public.');
        }
    }

    public function testEnumLabelsAreTranslationKeys(): void
    {
        self::assertSame('content.status.published', ContentStatus::Published->labelKey());
        self::assertSame('content.source.ai', ContentSource::Ai->labelKey());
        self::assertSame('content.area.school', TopicArea::School->labelKey());
    }

    public function testProfessionAndTopicRelations(): void
    {
        $profession = new Profession('fachinformatiker-ae', 'FIAE');
        $topic = new Topic($profession, TopicArea::School, 'lf-05', 'LF5');

        self::assertSame('fachinformatiker-ae', $profession->getSlug());
        self::assertTrue($profession->isActive());
        self::assertSame($profession, $topic->getProfession());
        self::assertSame(TopicArea::School, $topic->getArea());
        self::assertCount(0, $topic->getLessons());
    }

    public function testLessonDefaults(): void
    {
        $topic = $this->createTopic();
        $createdAt = new \DateTimeImmutable('2026-01-01 10:00:00');

        $lesson = new Lesson($topic, 'lektion', 'Lektion', 'Inhalt', ContentStatus::Submitted, ContentSource::Ai, $createdAt);

        self::assertSame($createdAt, $lesson->getCreatedAt());
        self::assertSame($createdAt, $lesson->getUpdatedAt());
        self::assertSame(ContentStatus::Submitted, $lesson->getStatus());
        self::assertSame(ContentSource::Ai, $lesson->getSource());
        self::assertNull($lesson->getReviewedBy());
        self::assertNull($lesson->getReviewedAt());
    }

    public function testUpdateContentDetectsChanges(): void
    {
        $lesson = new Lesson($this->createTopic(), 'lektion', 'Lektion', 'Alt', ContentStatus::Submitted, ContentSource::Ai);
        $before = $lesson->getUpdatedAt();

        self::assertFalse($lesson->updateContent('Lektion', 'Alt'));
        self::assertFalse($lesson->updateContent('Lektion', 'Alt'));

        self::assertTrue($lesson->updateContent('Neu', 'Neuer Inhalt'));
        self::assertSame('Neu', $lesson->getTitle());
        self::assertSame('Neuer Inhalt', $lesson->getBodyMarkdown());
        self::assertGreaterThanOrEqual($before, $lesson->getUpdatedAt());
    }

    public function testStatusChangeTouchesUpdatedAt(): void
    {
        $lesson = new Lesson($this->createTopic(), 'lektion', 'Lektion', 'Inhalt', ContentStatus::Submitted, ContentSource::Ai);
        $before = $lesson->getUpdatedAt();

        $lesson->setStatus(ContentStatus::Published);

        self::assertSame(ContentStatus::Published, $lesson->getStatus());
        self::assertGreaterThanOrEqual($before, $lesson->getUpdatedAt());
    }

    private function createTopic(): Topic
    {
        return new Topic(new Profession('fachinformatiker-ae', 'FIAE'), TopicArea::School, 'lf-05', 'LF5');
    }
}
