<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Profession;
use App\Entity\Topic;
use App\Entity\Upload;
use App\Entity\User;
use App\Enum\TopicArea;
use App\Enum\UploadStatus;
use App\Exception\InvalidUploadAssignmentException;
use App\Exception\InvalidUploadTransitionException;
use App\Service\UploadWorkflow;
use App\Tests\Support\DatabaseKernelTestCase;
use Doctrine\ORM\EntityManagerInterface;

final class UploadWorkflowTest extends DatabaseKernelTestCase
{
    public function testStartReviewRejectAndArchiveTransitions(): void
    {
        $workflow = $this->service(UploadWorkflow::class);
        $uploader = $this->createUser('uploader@example.com', 'SicheresPasswort1!');
        $upload = $this->createUpload($uploader);

        self::assertSame(UploadStatus::New, $upload->getStatus());
        $workflow->startReview($upload);
        self::assertSame(UploadStatus::InReview, $upload->getStatus());
        self::assertNull($upload->getReviewNote());

        try {
            $workflow->startReview($upload);
            self::fail('Expected InvalidUploadTransitionException when starting review twice.');
        } catch (InvalidUploadTransitionException) {
            $this->addToAssertionCount(1);
        }

        foreach (['   ', str_repeat('x', 501)] as $invalidReason) {
            try {
                $workflow->reject($upload, $invalidReason);
                self::fail('Expected InvalidArgumentException for an invalid rejection reason.');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $workflow->reject($upload, '  Contains personal data.  ');
        self::assertSame(UploadStatus::Rejected, $upload->getStatus());
        self::assertSame('Contains personal data.', $upload->getReviewNote());

        foreach (['reject', 'archive', 'startReview'] as $action) {
            try {
                if ('reject' === $action) {
                    $workflow->reject($upload, 'Again');
                } elseif ('archive' === $action) {
                    $workflow->archive($upload);
                } else {
                    $workflow->startReview($upload);
                }

                self::fail('Expected InvalidUploadTransitionException for rejected uploads.');
            } catch (InvalidUploadTransitionException) {
                $this->addToAssertionCount(1);
            }
        }

        $toArchive = $this->createUpload($uploader);
        $workflow->archive($toArchive);
        self::assertSame(UploadStatus::Archived, $toArchive->getStatus());

        foreach (['reject', 'archive', 'startReview'] as $action) {
            try {
                if ('reject' === $action) {
                    $workflow->reject($toArchive, 'Reason');
                } elseif ('archive' === $action) {
                    $workflow->archive($toArchive);
                } else {
                    $workflow->startReview($toArchive);
                }

                self::fail('Expected InvalidUploadTransitionException for archived uploads.');
            } catch (InvalidUploadTransitionException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testStartReviewAssignsReviewerUnlessAlreadyAssigned(): void
    {
        $workflow = $this->service(UploadWorkflow::class);
        $entityManager = $this->service(EntityManagerInterface::class);
        $uploader = $this->createUser('uploader@example.com', 'SicheresPasswort1!');
        $staff = $this->createUser('staff@example.com', 'SicheresPasswort1!');
        $staff->addRole(User::ROLE_MODERATOR);
        $otherStaff = $this->createUser('other@example.com', 'SicheresPasswort1!');
        $otherStaff->addRole(User::ROLE_GROUP_MANAGER);
        $entityManager->flush();

        $unassigned = $this->createUpload($uploader);
        $workflow->startReview($unassigned, $staff);
        self::assertSame(UploadStatus::InReview, $unassigned->getStatus());
        self::assertNotNull($unassigned->getAssignedTo());
        self::assertTrue($unassigned->getAssignedTo()->getId()->equals($staff->getId()));

        $alreadyAssigned = $this->createUpload($uploader);
        $alreadyAssigned->setAssignedTo($otherStaff);
        $workflow->startReview($alreadyAssigned, $staff);
        self::assertNotNull($alreadyAssigned->getAssignedTo());
        self::assertTrue($alreadyAssigned->getAssignedTo()->getId()->equals($otherStaff->getId()));

        $invalidReviewer = $this->createUpload($uploader);
        try {
            $workflow->startReview($invalidReviewer, $uploader);
            self::fail('Expected InvalidUploadAssignmentException for non-staff reviewer.');
        } catch (InvalidUploadAssignmentException) {
            $this->addToAssertionCount(1);
        }

        self::assertSame(UploadStatus::New, $invalidReviewer->getStatus());
        self::assertNull($invalidReviewer->getAssignedTo());
    }

    public function testMarkConvertedMarksUploadAsUsedInExercise(): void
    {
        $workflow = $this->service(UploadWorkflow::class);
        $uploader = $this->createUser('uploader@example.com', 'SicheresPasswort1!');

        foreach ([UploadStatus::New, UploadStatus::InReview] as $status) {
            $upload = $this->createUpload($uploader, $status);
            $workflow->markConverted($upload);
            self::assertSame(UploadStatus::Converted, $upload->getStatus());
            self::assertNull($upload->getReviewNote());
        }

        $converted = $this->createUpload($uploader, UploadStatus::Converted);
        $updatedAt = $converted->getUpdatedAt();
        $workflow->markConverted($converted);
        self::assertSame(UploadStatus::Converted, $converted->getStatus());
        self::assertSame($updatedAt, $converted->getUpdatedAt());

        foreach ([UploadStatus::Rejected, UploadStatus::Archived] as $status) {
            $upload = $this->createUpload($uploader, $status);
            $upload->setReviewNote('Keep this note');

            try {
                $workflow->markConverted($upload);
                self::fail('Expected InvalidUploadTransitionException for rejected or archived uploads.');
            } catch (InvalidUploadTransitionException) {
                $this->addToAssertionCount(1);
            }

            self::assertSame($status, $upload->getStatus());
            self::assertSame('Keep this note', $upload->getReviewNote());
        }
    }

    public function testUpdateCategorizationValidatesTopicAndStaff(): void
    {
        $workflow = $this->service(UploadWorkflow::class);
        $entityManager = $this->service(EntityManagerInterface::class);
        $uploader = $this->createUser('uploader@example.com', 'SicheresPasswort1!');
        $staff = $this->createUser('staff@example.com', 'SicheresPasswort1!');
        $staff->addRole(User::ROLE_MODERATOR);
        $inactiveStaff = $this->createUser('inactive@example.com', 'SicheresPasswort1!');
        $inactiveStaff->addRole(User::ROLE_GROUP_MANAGER);
        $inactiveStaff->deactivate();
        $regularUser = $this->createUser('user@example.com', 'SicheresPasswort1!');
        $entityManager->flush();

        $professionA = new Profession('prof-a', 'Profession A');
        $professionB = new Profession('prof-b', 'Profession B');
        $topicA = new Topic($professionA, TopicArea::School, 'lf-05', 'LF5');
        $entityManager->persist($professionA);
        $entityManager->persist($professionB);
        $entityManager->persist($topicA);
        $entityManager->flush();

        $upload = $this->createUpload($uploader);

        // A selected topic determines the profession when none was chosen.
        $workflow->updateCategorization($upload, null, $topicA, $staff);
        self::assertNotNull($upload->getProfession());
        self::assertTrue($upload->getProfession()->getId()->equals($professionA->getId()));
        self::assertNotNull($upload->getTopic());
        self::assertTrue($upload->getTopic()->getId()->equals($topicA->getId()));
        self::assertNotNull($upload->getAssignedTo());
        self::assertTrue($upload->getAssignedTo()->getId()->equals($staff->getId()));

        try {
            $workflow->updateCategorization($upload, $professionB, $topicA, $staff);
            self::fail('Expected InvalidUploadAssignmentException for mismatching profession/topic.');
        } catch (InvalidUploadAssignmentException $exception) {
            self::assertSame('admin.uploads.error.topic_profession_mismatch', $exception->getMessageKey());
            self::assertSame('topic', $exception->getField());
        }

        self::assertNotNull($upload->getProfession());
        self::assertTrue($upload->getProfession()->getId()->equals($professionA->getId()));

        foreach ([$regularUser, $inactiveStaff] as $invalidAssignee) {
            try {
                $workflow->updateCategorization($upload, $professionA, $topicA, $invalidAssignee);
                self::fail('Expected InvalidUploadAssignmentException for non-staff assignee.');
            } catch (InvalidUploadAssignmentException $exception) {
                self::assertSame('admin.uploads.error.assigned_not_staff', $exception->getMessageKey());
                self::assertSame('assignedTo', $exception->getField());
            }
        }

        $workflow->updateCategorization($upload, null, null, null);
        self::assertNull($upload->getProfession());
        self::assertNull($upload->getTopic());
        self::assertNull($upload->getAssignedTo());
    }

    public function testCanCreateExerciseOnlyForActiveWorkflowStatuses(): void
    {
        $workflow = $this->service(UploadWorkflow::class);
        $uploader = $this->createUser('uploader@example.com', 'SicheresPasswort1!');
        $upload = $this->createUpload($uploader);

        $expected = [
            UploadStatus::New->value => true,
            UploadStatus::InReview->value => true,
            UploadStatus::Converted->value => true,
            UploadStatus::Rejected->value => false,
            UploadStatus::Archived->value => false,
        ];

        foreach (UploadStatus::cases() as $status) {
            $upload->setStatus($status);
            self::assertSame($expected[$status->value], $workflow->canCreateExercise($upload));
        }
    }

    private function createUpload(User $uploader, UploadStatus $status = UploadStatus::New): Upload
    {
        $upload = new Upload(
            $uploader,
            'klausur.png',
            '00000000-0000-4000-8000-000000000000',
            'image/png',
            1234,
            'Notiz',
            new \DateTimeImmutable(),
        );

        if (UploadStatus::New !== $status) {
            $upload->setStatus($status);
        }

        return $upload;
    }
}
