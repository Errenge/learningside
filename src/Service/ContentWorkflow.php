<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\DailyFact;
use App\Entity\Exercise;
use App\Entity\ExerciseRevision;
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
    ];

    private const int MAX_REVIEW_NOTE_LENGTH = 500;

    public function publish(Lesson $lesson, User $reviewer): void
    {
        if (!\in_array($lesson->getStatus(), self::PUBLISHABLE_STATUSES, true)) {
            throw new InvalidContentTransitionException(\sprintf('Lesson "%s" cannot be published from status "%s".', $lesson->getSlug(), $lesson->getStatus()->value));
        }

        $lesson->setStatus(ContentStatus::Published);
        $lesson->setReviewedBy($reviewer);
        $lesson->setReviewedAt(new \DateTimeImmutable());
        $lesson->setReviewNote(null);
    }

    public function submitForReview(Lesson $lesson): void
    {
        if (ContentStatus::Draft !== $lesson->getStatus()) {
            throw new InvalidContentTransitionException(\sprintf('Lesson "%s" cannot be submitted from status "%s".', $lesson->getSlug(), $lesson->getStatus()->value));
        }

        $lesson->setStatus(ContentStatus::Submitted);
        $lesson->setReviewedBy(null);
        $lesson->setReviewedAt(null);
        $lesson->setReviewNote(null);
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
        $lesson->setReviewNote(null);
    }

    public function publishExercise(Exercise $exercise, User $reviewer): void
    {
        if (!\in_array($exercise->getStatus(), self::PUBLISHABLE_STATUSES, true)) {
            throw new InvalidContentTransitionException(\sprintf('Exercise "%s" cannot be published from status "%s".', $exercise->getSlug(), $exercise->getStatus()->value));
        }

        $exercise->setStatus(ContentStatus::Published);
        $exercise->setReviewedBy($reviewer);
        $exercise->setReviewedAt(new \DateTimeImmutable());
        $exercise->setReviewNote(null);
    }

    public function submitExerciseForReview(Exercise $exercise): void
    {
        if (ContentStatus::Draft !== $exercise->getStatus()) {
            throw new InvalidContentTransitionException(\sprintf('Exercise "%s" cannot be submitted from status "%s".', $exercise->getSlug(), $exercise->getStatus()->value));
        }

        $exercise->setStatus(ContentStatus::Submitted);
        $exercise->setReviewedBy(null);
        $exercise->setReviewedAt(null);
        $exercise->setReviewNote(null);
    }

    public function requireExerciseReviewAfterChange(Exercise $exercise): void
    {
        if (ContentStatus::Published !== $exercise->getStatus()) {
            return;
        }

        $exercise->setStatus(ContentStatus::Submitted);
        $exercise->setReviewedBy(null);
        $exercise->setReviewedAt(null);
        $exercise->setReviewNote(null);
    }

    public function rejectExercise(Exercise $exercise, User $reviewer, string $reason): void
    {
        if (!\in_array($exercise->getStatus(), self::PUBLISHABLE_STATUSES, true)) {
            throw new InvalidContentTransitionException(\sprintf('Exercise "%s" cannot be rejected from status "%s".', $exercise->getSlug(), $exercise->getStatus()->value));
        }

        $reason = $this->validateReason($reason);

        $exercise->setStatus(ContentStatus::Rejected);
        $exercise->setReviewedBy($reviewer);
        $exercise->setReviewedAt(new \DateTimeImmutable());
        $exercise->setReviewNote($reason);
    }

    public function publishExerciseRevision(Exercise $exercise, ExerciseRevision $revision, User $reviewer): void
    {
        $this->assertRevisionBelongsToExercise($exercise, $revision);

        if (!\in_array($revision->getStatus(), self::PUBLISHABLE_STATUSES, true)) {
            throw new InvalidContentTransitionException(\sprintf('Revision %d cannot be published from status "%s".', $revision->getVersionNumber(), $revision->getStatus()->value));
        }

        $exerciseStatus = $exercise->getStatus();

        if (ContentStatus::Published !== $exerciseStatus && !\in_array($exerciseStatus, self::PUBLISHABLE_STATUSES, true)) {
            throw new InvalidContentTransitionException(\sprintf('Exercise "%s" cannot be published from status "%s".', $exercise->getSlug(), $exerciseStatus->value));
        }

        $reviewedAt = new \DateTimeImmutable();
        $exercise->setSlug($revision->getSlug());
        $exercise->updateContent(
            $revision->getQuestionMarkdown(),
            $revision->getExplanationMarkdown(),
            $revision->getDifficulty(),
            $revision->getType(),
            $revision->getSampleSolutionMarkdown(),
        );
        $exercise->syncOptions($revision->getOptionsForSync());
        $exercise->setSource($revision->getSource());
        $exercise->setStatus(ContentStatus::Published);
        $exercise->setReviewedBy($reviewer);
        $exercise->setReviewedAt($reviewedAt);
        $exercise->setReviewNote(null);

        $revision->setStatus(ContentStatus::Published);
        $revision->setReviewedBy($reviewer);
        $revision->setReviewedAt($reviewedAt);
        $revision->setReviewNote(null);
    }

    public function rejectExerciseRevision(Exercise $exercise, ExerciseRevision $revision, User $reviewer, string $reason): void
    {
        $this->assertRevisionBelongsToExercise($exercise, $revision);

        if (!\in_array($revision->getStatus(), self::PUBLISHABLE_STATUSES, true)) {
            throw new InvalidContentTransitionException(\sprintf('Revision %d cannot be rejected from status "%s".', $revision->getVersionNumber(), $revision->getStatus()->value));
        }

        $exerciseStatus = $exercise->getStatus();

        if (ContentStatus::Published !== $exerciseStatus && !\in_array($exerciseStatus, self::PUBLISHABLE_STATUSES, true)) {
            throw new InvalidContentTransitionException(\sprintf('Exercise "%s" cannot be rejected from status "%s".', $exercise->getSlug(), $exerciseStatus->value));
        }

        $reason = $this->validateReason($reason);
        $reviewedAt = new \DateTimeImmutable();
        $revision->setStatus(ContentStatus::Rejected);
        $revision->setReviewedBy($reviewer);
        $revision->setReviewedAt($reviewedAt);
        $revision->setReviewNote($reason);

        if (ContentStatus::Published !== $exerciseStatus) {
            $exercise->setStatus(ContentStatus::Rejected);
            $exercise->setReviewedBy($reviewer);
            $exercise->setReviewedAt($reviewedAt);
            $exercise->setReviewNote($reason);
        }
    }

    private function assertRevisionBelongsToExercise(Exercise $exercise, ExerciseRevision $revision): void
    {
        if (!$revision->getExercise()->getId()->equals($exercise->getId())) {
            throw new \InvalidArgumentException('Revision does not belong to exercise.');
        }
    }

    public function publishFact(DailyFact $fact, User $reviewer): void
    {
        if (!\in_array($fact->getStatus(), self::PUBLISHABLE_STATUSES, true)) {
            throw new InvalidContentTransitionException(\sprintf('Fact "%s" cannot be published from status "%s".', $fact->getKey(), $fact->getStatus()->value));
        }

        $fact->setStatus(ContentStatus::Published);
        $fact->setReviewedBy($reviewer);
        $fact->setReviewedAt(new \DateTimeImmutable());
        $fact->setReviewNote(null);
    }

    public function submitFactForReview(DailyFact $fact): void
    {
        if (ContentStatus::Draft !== $fact->getStatus()) {
            throw new InvalidContentTransitionException(\sprintf('Fact "%s" cannot be submitted from status "%s".', $fact->getKey(), $fact->getStatus()->value));
        }

        $fact->setStatus(ContentStatus::Submitted);
        $fact->setReviewedBy(null);
        $fact->setReviewedAt(null);
        $fact->setReviewNote(null);
    }

    public function requireFactReviewAfterChange(DailyFact $fact): void
    {
        if (ContentStatus::Published !== $fact->getStatus()) {
            return;
        }

        $fact->setStatus(ContentStatus::Submitted);
        $fact->setReviewedBy(null);
        $fact->setReviewedAt(null);
        $fact->setReviewNote(null);
    }

    public function reject(Lesson $lesson, User $reviewer, string $reason): void
    {
        if (!\in_array($lesson->getStatus(), self::PUBLISHABLE_STATUSES, true)) {
            throw new InvalidContentTransitionException(\sprintf('Lesson "%s" cannot be rejected from status "%s".', $lesson->getSlug(), $lesson->getStatus()->value));
        }

        $reason = $this->validateReason($reason);

        $lesson->setStatus(ContentStatus::Rejected);
        $lesson->setReviewedBy($reviewer);
        $lesson->setReviewedAt(new \DateTimeImmutable());
        $lesson->setReviewNote($reason);
    }

    public function rejectFact(DailyFact $fact, User $reviewer, string $reason): void
    {
        if (!\in_array($fact->getStatus(), self::PUBLISHABLE_STATUSES, true)) {
            throw new InvalidContentTransitionException(\sprintf('Fact "%s" cannot be rejected from status "%s".', $fact->getKey(), $fact->getStatus()->value));
        }

        $reason = $this->validateReason($reason);

        $fact->setStatus(ContentStatus::Rejected);
        $fact->setReviewedBy($reviewer);
        $fact->setReviewedAt(new \DateTimeImmutable());
        $fact->setReviewNote($reason);
    }

    private function validateReason(string $reason): string
    {
        $reason = trim($reason);

        if ('' === $reason) {
            throw new \InvalidArgumentException('A rejection reason is required.');
        }

        if (mb_strlen($reason) > self::MAX_REVIEW_NOTE_LENGTH) {
            throw new \InvalidArgumentException(\sprintf('The rejection reason must not exceed %d characters.', self::MAX_REVIEW_NOTE_LENGTH));
        }

        return $reason;
    }
}
