<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Lesson;
use App\Entity\User;
use App\Enum\ContentStatus;
use App\Exception\InvalidContentTransitionException;

/**
 * Erzwingt die erlaubten Content-Workflow-Übergänge serverseitig
 * (siehe docs/04-datenmodell.md). UI und Commands nutzen denselben Service.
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
            throw new InvalidContentTransitionException(\sprintf('Lektion "%s" kann aus Status "%s" nicht veröffentlicht werden.', $lesson->getSlug(), $lesson->getStatus()->label()));
        }

        $lesson->setStatus(ContentStatus::Published);
        $lesson->setReviewedBy($reviewer);
        $lesson->setReviewedAt(new \DateTimeImmutable());
    }

    public function submitForReview(Lesson $lesson): void
    {
        if (ContentStatus::Draft !== $lesson->getStatus()) {
            throw new InvalidContentTransitionException(\sprintf('Lektion "%s" kann aus Status "%s" nicht eingereicht werden.', $lesson->getSlug(), $lesson->getStatus()->label()));
        }

        $lesson->setStatus(ContentStatus::Submitted);
    }

    /**
     * Nach inhaltlicher Änderung muss ein veröffentlichter Inhalt neu geprüft werden.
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
}
