<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Profession;
use App\Entity\Topic;
use App\Entity\Upload;
use App\Entity\User;
use App\Enum\UploadStatus;
use App\Exception\InvalidUploadAssignmentException;
use App\Exception\InvalidUploadTransitionException;

/**
 * Enforces the upload review workflow (see docs/04-datenmodell.md) and manual
 * categorisation/assignment.
 */
final class UploadWorkflow
{
    private const int MAX_REVIEW_NOTE_LENGTH = 500;

    /**
     * Starts the review and optionally assigns the upload to the reviewer when
     * it is not assigned yet (existing assignments are kept).
     */
    public function startReview(Upload $upload, ?User $reviewer = null): void
    {
        if (UploadStatus::New !== $upload->getStatus()) {
            throw new InvalidUploadTransitionException(\sprintf('Upload "%s" cannot start review from status "%s".', $upload->getId()->toRfc4122(), $upload->getStatus()->value));
        }

        if (null !== $reviewer && (!$reviewer->isActive() || !$reviewer->isStaff())) {
            throw new InvalidUploadAssignmentException('admin.uploads.error.assigned_not_staff', 'assignedTo');
        }

        $upload->setStatus(UploadStatus::InReview);
        $upload->setReviewNote(null);

        if (null !== $reviewer && null === $upload->getAssignedTo()) {
            $upload->setAssignedTo($reviewer);
        }
    }

    public function reject(Upload $upload, string $reason): void
    {
        if (!\in_array($upload->getStatus(), [UploadStatus::New, UploadStatus::InReview], true)) {
            throw new InvalidUploadTransitionException(\sprintf('Upload "%s" cannot be rejected from status "%s".', $upload->getId()->toRfc4122(), $upload->getStatus()->value));
        }

        $reason = trim($reason);

        if ('' === $reason) {
            throw new \InvalidArgumentException('A rejection reason is required.');
        }

        if (mb_strlen($reason) > self::MAX_REVIEW_NOTE_LENGTH) {
            throw new \InvalidArgumentException(\sprintf('The rejection reason must not exceed %d characters.', self::MAX_REVIEW_NOTE_LENGTH));
        }

        $upload->setStatus(UploadStatus::Rejected);
        $upload->setReviewNote($reason);
    }

    public function archive(Upload $upload): void
    {
        if (!\in_array($upload->getStatus(), [UploadStatus::New, UploadStatus::InReview], true)) {
            throw new InvalidUploadTransitionException(\sprintf('Upload "%s" cannot be archived from status "%s".', $upload->getId()->toRfc4122(), $upload->getStatus()->value));
        }

        $upload->setStatus(UploadStatus::Archived);
    }

    /**
     * Marks an upload as used in an exercise once that exercise is published.
     */
    public function markConverted(Upload $upload): void
    {
        if (UploadStatus::Converted === $upload->getStatus()) {
            return;
        }

        if (!\in_array($upload->getStatus(), [UploadStatus::New, UploadStatus::InReview], true)) {
            throw new InvalidUploadTransitionException(\sprintf('Upload "%s" cannot be converted from status "%s".', $upload->getId()->toRfc4122(), $upload->getStatus()->value));
        }

        $upload->setStatus(UploadStatus::Converted);
    }

    /**
     * Updates manual categorisation and assignment. A selected topic determines
     * the profession when none was chosen; mismatches are rejected server-side.
     */
    public function updateCategorization(
        Upload $upload,
        ?Profession $profession,
        ?Topic $topic,
        ?User $assignedTo,
    ): void {
        if (null !== $topic) {
            if (null === $profession) {
                $profession = $topic->getProfession();
            } elseif (!$profession->getId()->equals($topic->getProfession()->getId())) {
                throw new InvalidUploadAssignmentException('admin.uploads.error.topic_profession_mismatch', 'topic');
            }
        }

        if (null !== $assignedTo && (!$assignedTo->isActive() || !$assignedTo->isStaff())) {
            $currentAssignee = $upload->getAssignedTo();

            // Preserve an existing (now inactive) assignment unless it is being changed.
            if (null === $currentAssignee || !$currentAssignee->getId()->equals($assignedTo->getId())) {
                throw new InvalidUploadAssignmentException('admin.uploads.error.assigned_not_staff', 'assignedTo');
            }
        }

        $upload->setProfession($profession);
        $upload->setTopic($topic);
        $upload->setAssignedTo($assignedTo);
    }

    public function canCreateExercise(Upload $upload): bool
    {
        return !\in_array($upload->getStatus(), [UploadStatus::Rejected, UploadStatus::Archived], true);
    }
}
