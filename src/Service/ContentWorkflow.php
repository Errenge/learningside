<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\DailyFact;
use App\Entity\Lesson;
use App\Entity\User;
use App\Enum\ContentStatus;
use App\Exception\InvalidContentTransitionException;

/**
 * Enforces the allowed content workflow transitions server-side
 * (see docs/04-datenmodell.md). UI and commands use the same service.
 */
final class ContentWorkflow
{
    /**
     * @var list<ContentStatus>
     */
    private const array PUBLISHABLE_STATUSES = [
        ContentStatus::Submitted,
        ContentStatus::InReview,
        ContentStatus::Flagged,
    ];

    public function publish(Lesson $lesson, User $reviewer): void
    {
        if (!\in_array($lesson->getStatus(), self::PUBLISHABLE_STATUSES, true)) {
            throw new InvalidContentTransitionException(\sprintf('Lesson "%s" cannot be published from status "%s".', $lesson->getSlug(), $lesson->getStatus()->value));
        }

        $lesson->setStatus(ContentStatus::Published);
        $lesson->setReviewedBy($reviewer);
        $lesson->setReviewedAt(new \DateTimeImmutable());
    }

    public function submitForReview(Lesson $lesson): void
    {
        if (ContentStatus::Draft !== $lesson->getStatus()) {
            throw new InvalidContentTransitionException(\sprintf('Lesson "%s" cannot be submitted from status "%s".', $lesson->getSlug(), $lesson->getStatus()->value));
        }

        $lesson->setStatus(ContentStatus::Submitted);
    }

    /**
     * After a content change, published content has to be reviewed again.
     */
    public function requireReviewAfterChange(Lesson $lesson): void
    {
        if (ContentStatus::Published !== $lesson->getStatus()) {
            return;
        }

        $lesson->setStatus(ContentStatus::Submitted);
        $lesson->setReviewedBy(null);
        $lesson->setReviewedAt(null);
    }

    public function publishFact(DailyFact $fact, User $reviewer): void
    {
        if (!\in_array($fact->getStatus(), self::PUBLISHABLE_STATUSES, true)) {
            throw new InvalidContentTransitionException(\sprintf('Fact "%s" cannot be published from status "%s".', $fact->getKey(), $fact->getStatus()->value));
        }

        $fact->setStatus(ContentStatus::Published);
        $fact->setReviewedBy($reviewer);
        $fact->setReviewedAt(new \DateTimeImmutable());
    }

    public function requireFactReviewAfterChange(DailyFact $fact): void
    {
        if (ContentStatus::Published !== $fact->getStatus()) {
            return;
        }

        $fact->setStatus(ContentStatus::Submitted);
        $fact->setReviewedBy(null);
        $fact->setReviewedAt(null);
    }
}
