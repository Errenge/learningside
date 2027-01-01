<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\PublishExerciseCommand;
use App\Entity\Exercise;
use App\Entity\ExerciseRevision;
use App\Entity\Lesson;
use App\Entity\Profession;
use App\Entity\Topic;
use App\Entity\Upload;
use App\Entity\User;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\Difficulty;
use App\Enum\ExerciseType;
use App\Enum\TopicArea;
use App\Enum\UploadStatus;
use App\Repository\ExerciseRepository;
use App\Repository\ExerciseRevisionRepository;
use App\Repository\UploadRepository;
use App\Service\ExerciseRevisionService;
use App\Tests\Support\DatabaseKernelTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class PublishExerciseCommandTest extends DatabaseKernelTestCase
{
    public function testPublishesSubmittedExerciseWithReviewer(): void
    {
        $admin = $this->createAdmin('admin@example.com');
        $exercise = $this->createExercise(ContentStatus::Submitted);
        $exercise->setReviewNote('Old note');
        $this->service(EntityManagerInterface::class)->flush();

        $tester = new CommandTester($this->service(PublishExerciseCommand::class));
        $exitCode = $tester->execute([
            'topic' => 'lf-05',
            'exercise' => 'oop-basics',
            '--reviewer' => 'admin@example.com',
        ]);

        self::assertSame(Command::SUCCESS, $exitCode);

        $reloaded = $this->findExercise($exercise->getId()->toRfc4122());
        self::assertSame(ContentStatus::Published, $reloaded->getStatus());
        self::assertNotNull($reloaded->getReviewedBy());
        self::assertSame($admin->getEmail(), $reloaded->getReviewedBy()->getEmail());
        self::assertNotNull($reloaded->getReviewedAt());
        self::assertNull($reloaded->getReviewNote());

        $history = $this->service(ExerciseRevisionRepository::class)->findHistory($reloaded);
        self::assertCount(1, $history);
        self::assertSame(ContentStatus::Published, $history[0]->getStatus());
    }

    public function testPublishesPendingChangeOfPublishedExerciseAndKeepsHistory(): void
    {
        $admin = $this->createAdmin('admin@example.com');
        $exercise = $this->createExercise(ContentStatus::Published);
        $exerciseId = $exercise->getId()->toRfc4122();
        $em = $this->service(EntityManagerInterface::class);
        $revisions = $this->service(ExerciseRevisionService::class);
        $revisions->ensurePublishedRevision($exercise);
        $em->flush();

        $pending = $revisions->stagePublishedChange(
            $exercise,
            'oop-basics',
            ExerciseType::McSingle,
            Difficulty::Medium,
            'Neue Frage?',
            'Neue Erklärung.',
            [['text' => 'Neu richtig', 'isCorrect' => true], ['text' => 'Neu falsch', 'isCorrect' => false]],
            ContentSource::Ai,
        );
        self::assertInstanceOf(ExerciseRevision::class, $pending);
        $pendingId = $pending->getId()->toRfc4122();
        $em->flush();

        $tester = new CommandTester($this->service(PublishExerciseCommand::class));
        self::assertSame(Command::SUCCESS, $tester->execute([
            'topic' => 'lf-05',
            'exercise' => 'oop-basics',
            '--reviewer' => 'admin@example.com',
        ]));

        $em->clear();
        $reloaded = $this->findExercise($exerciseId);
        self::assertSame(ContentStatus::Published, $reloaded->getStatus());
        self::assertSame('Neue Frage?', $reloaded->getQuestionMarkdown());
        self::assertSame(Difficulty::Medium, $reloaded->getDifficulty());
        self::assertSame($admin->getEmail(), $reloaded->getReviewedBy()?->getEmail());
        $options = array_values($reloaded->getOptions()->toArray());
        self::assertSame('Neu richtig', $options[0]->getText());

        $history = $this->service(ExerciseRevisionRepository::class)->findHistory($reloaded);
        self::assertCount(2, $history);
        self::assertSame(2, $history[0]->getVersionNumber());
        self::assertSame(ContentStatus::Published, $history[0]->getStatus());
        self::assertSame($pendingId, $history[0]->getId()->toRfc4122());
        self::assertSame(1, $history[1]->getVersionNumber());
        self::assertSame('Was ist eine Klasse?', $history[1]->getQuestionMarkdown());
    }

    public function testPublishRejectsPendingRevisionSlugConflictWithoutChangingLiveExercise(): void
    {
        $this->createAdmin('admin@example.com');
        $exercise = $this->createExercise(ContentStatus::Published);
        $exerciseId = $exercise->getId()->toRfc4122();
        $em = $this->service(EntityManagerInterface::class);
        $revisions = $this->service(ExerciseRevisionService::class);
        $revisions->ensurePublishedRevision($exercise);
        $em->flush();

        $pending = $revisions->stagePublishedChange(
            $exercise,
            'oop-basics',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Geänderte Frage?',
            'Geänderte Erklärung.',
            [['text' => 'Neu richtig', 'isCorrect' => true], ['text' => 'Neu falsch', 'isCorrect' => false]],
            ContentSource::Ai,
        );
        self::assertInstanceOf(ExerciseRevision::class, $pending);
        $revisions->changePendingRevisionSlug($pending, 'free-slug');
        $em->flush();

        $other = new Exercise(
            $exercise->getTopic(),
            'free-slug',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Andere Aufgabe?',
            'Andere Erklärung.',
            ContentStatus::Submitted,
            ContentSource::Human,
            $exercise->getLesson(),
        );
        $em->persist($other);
        $em->flush();

        $tester = new CommandTester($this->service(PublishExerciseCommand::class));
        $exitCode = $tester->execute([
            'topic' => 'lf-05',
            'exercise' => 'oop-basics',
            '--reviewer' => 'admin@example.com',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('already exists', $tester->getDisplay());

        $em->clear();
        $reloaded = $this->findExercise($exerciseId);
        self::assertSame(ContentStatus::Published, $reloaded->getStatus());
        self::assertSame('oop-basics', $reloaded->getSlug());
        self::assertSame('Was ist eine Klasse?', $reloaded->getQuestionMarkdown());
        $stillPending = $this->service(ExerciseRevisionRepository::class)->findPendingForExercise($reloaded);
        self::assertInstanceOf(ExerciseRevision::class, $stillPending);
        self::assertSame(ContentStatus::Submitted, $stillPending->getStatus());
    }

    public function testPublishWithSlugRenamesPendingChangeBeforeApproval(): void
    {
        $this->createAdmin('admin@example.com');
        $exercise = $this->createExercise(ContentStatus::Published);
        $exerciseId = $exercise->getId()->toRfc4122();
        $em = $this->service(EntityManagerInterface::class);
        $revisions = $this->service(ExerciseRevisionService::class);
        $revisions->ensurePublishedRevision($exercise);
        $em->flush();

        $revisions->stagePublishedChange(
            $exercise,
            'oop-basics',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Geänderte Frage?',
            'Geänderte Erklärung.',
            [['text' => 'Neu richtig', 'isCorrect' => true], ['text' => 'Neu falsch', 'isCorrect' => false]],
            ContentSource::Ai,
        );
        $em->flush();

        $tester = new CommandTester($this->service(PublishExerciseCommand::class));
        self::assertSame(Command::SUCCESS, $tester->execute([
            'topic' => 'lf-05',
            'exercise' => 'oop-basics',
            '--reviewer' => 'admin@example.com',
            '--slug' => 'oop-renamed',
        ]));

        $em->clear();
        $reloaded = $this->findExercise($exerciseId);
        self::assertSame('oop-renamed', $reloaded->getSlug());
        self::assertSame('Geänderte Frage?', $reloaded->getQuestionMarkdown());
        self::assertSame('oop-renamed', $this->service(ExerciseRevisionRepository::class)->findHistory($reloaded)[0]->getSlug());
    }

    public function testPublishMarksLinkedUploadConverted(): void
    {
        $this->createAdmin('admin@example.com');
        $entityManager = $this->service(EntityManagerInterface::class);
        $upload = $this->createLinkedUpload(UploadStatus::InReview);
        $exercise = $this->createExercise(ContentStatus::Submitted);
        $exercise->setCreatedFromUpload($upload);
        $entityManager->flush();
        $uploadId = $upload->getId()->toRfc4122();

        $tester = new CommandTester($this->service(PublishExerciseCommand::class));
        $exitCode = $tester->execute([
            'topic' => 'lf-05',
            'exercise' => 'oop-basics',
            '--reviewer' => 'admin@example.com',
        ]);

        self::assertSame(Command::SUCCESS, $exitCode);
        $entityManager->clear();
        $reloadedUpload = $this->service(UploadRepository::class)->findOneById($uploadId);
        self::assertInstanceOf(Upload::class, $reloadedUpload);
        self::assertSame(UploadStatus::Converted, $reloadedUpload->getStatus());
        self::assertNull($reloadedUpload->getReviewNote());
        self::assertSame(ContentStatus::Published, $this->findExercise($exercise->getId()->toRfc4122())->getStatus());
    }

    public function testPublishFailsWhenLinkedUploadWasRejected(): void
    {
        $this->createAdmin('admin@example.com');
        $entityManager = $this->service(EntityManagerInterface::class);
        $upload = $this->createLinkedUpload(UploadStatus::Rejected);
        $upload->setReviewNote('Rejected source.');
        $exercise = $this->createExercise(ContentStatus::Submitted);
        $exercise->setCreatedFromUpload($upload);
        $entityManager->flush();
        $uploadId = $upload->getId()->toRfc4122();
        $exerciseId = $exercise->getId()->toRfc4122();

        $tester = new CommandTester($this->service(PublishExerciseCommand::class));
        $exitCode = $tester->execute([
            'topic' => 'lf-05',
            'exercise' => 'oop-basics',
            '--reviewer' => 'admin@example.com',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('cannot be converted', $tester->getDisplay());
        $entityManager->clear();
        self::assertSame(ContentStatus::Submitted, $this->findExercise($exerciseId)->getStatus());
        $reloadedUpload = $this->service(UploadRepository::class)->findOneById($uploadId);
        self::assertInstanceOf(Upload::class, $reloadedUpload);
        self::assertSame(UploadStatus::Rejected, $reloadedUpload->getStatus());
        self::assertSame('Rejected source.', $reloadedUpload->getReviewNote());
    }

    public function testRejectsSlugOptionWithoutPendingRevision(): void
    {
        $this->createAdmin('admin@example.com');
        $this->createExercise(ContentStatus::Submitted);

        $tester = new CommandTester($this->service(PublishExerciseCommand::class));
        $exitCode = $tester->execute([
            'topic' => 'lf-05',
            'exercise' => 'oop-basics',
            '--reviewer' => 'admin@example.com',
            '--slug' => 'unexpected',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('No pending revision exists', $tester->getDisplay());
    }

    public function testModeratorCanPublishExercise(): void
    {
        $moderator = $this->createUser('mod@example.com', 'SicheresPasswort1!');
        $moderator->addRole(User::ROLE_MODERATOR);
        $this->service(EntityManagerInterface::class)->flush();
        $exercise = $this->createExercise(ContentStatus::InReview);

        $tester = new CommandTester($this->service(PublishExerciseCommand::class));
        $exitCode = $tester->execute([
            'topic' => 'lf-05',
            'exercise' => 'oop-basics',
            '--reviewer' => 'mod@example.com',
        ]);

        self::assertSame(Command::SUCCESS, $exitCode);
        $reloaded = $this->findExercise($exercise->getId()->toRfc4122());
        self::assertSame(ContentStatus::Published, $reloaded->getStatus());
        self::assertSame($moderator->getId()->toRfc4122(), $reloaded->getReviewedBy()?->getId()->toRfc4122());
    }

    public function testRejectsNonAdminReviewer(): void
    {
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $exercise = $this->createExercise(ContentStatus::Submitted);

        $tester = new CommandTester($this->service(PublishExerciseCommand::class));
        $exitCode = $tester->execute([
            'topic' => 'lf-05',
            'exercise' => 'oop-basics',
            '--reviewer' => 'azubi@example.com',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('ROLE_ADMIN or ROLE_MODERATOR', $tester->getDisplay());
        self::assertSame(ContentStatus::Submitted, $this->findExercise($exercise->getId()->toRfc4122())->getStatus());
    }

    public function testRejectsDraftExercise(): void
    {
        $this->createAdmin('admin@example.com');
        $exercise = $this->createExercise(ContentStatus::Draft);

        $tester = new CommandTester($this->service(PublishExerciseCommand::class));
        $exitCode = $tester->execute([
            'topic' => 'lf-05',
            'exercise' => 'oop-basics',
            '--reviewer' => 'admin@example.com',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertSame(ContentStatus::Draft, $this->findExercise($exercise->getId()->toRfc4122())->getStatus());
    }

    public function testRejectsUnknownTopicAndExercise(): void
    {
        $this->createAdmin('admin@example.com');
        $this->createExercise(ContentStatus::Submitted);

        $tester = new CommandTester($this->service(PublishExerciseCommand::class));

        self::assertSame(Command::FAILURE, $tester->execute([
            'topic' => 'unknown-topic',
            'exercise' => 'oop-basics',
            '--reviewer' => 'admin@example.com',
        ]));
        self::assertStringContainsString('Topic "unknown-topic" not found', $tester->getDisplay());

        self::assertSame(Command::FAILURE, $tester->execute([
            'topic' => 'lf-05',
            'exercise' => 'unknown-exercise',
            '--reviewer' => 'admin@example.com',
        ]));
        self::assertStringContainsString('Exercise "unknown-exercise" not found', $tester->getDisplay());
    }

    public function testRejectsUnknownReviewer(): void
    {
        $this->createExercise(ContentStatus::Submitted);

        $tester = new CommandTester($this->service(PublishExerciseCommand::class));
        $exitCode = $tester->execute([
            'topic' => 'lf-05',
            'exercise' => 'oop-basics',
            '--reviewer' => 'nobody@example.com',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('Reviewer "nobody@example.com" not found', $tester->getDisplay());
    }

    public function testRejectsMissingReviewer(): void
    {
        $this->createExercise(ContentStatus::Submitted);

        $tester = new CommandTester($this->service(PublishExerciseCommand::class));
        $exitCode = $tester->execute([
            'topic' => 'lf-05',
            'exercise' => 'oop-basics',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('Please provide topic, exercise and --reviewer=<email>.', $tester->getDisplay());
    }

    private function createLinkedUpload(UploadStatus $status): Upload
    {
        $entityManager = $this->service(EntityManagerInterface::class);
        $uploader = $this->createUser('uploader@example.com', 'SicheresPasswort1!');
        $upload = new Upload(
            $uploader,
            'klausur.pdf',
            '00000000-0000-4000-8000-000000000000',
            'application/pdf',
            1024,
            null,
            new \DateTimeImmutable(),
        );
        $upload->setStatus($status);
        $entityManager->persist($upload);

        return $upload;
    }

    private function createAdmin(string $email): User
    {
        $user = $this->createUser($email, 'SicheresPasswort1!');
        $user->addRole(User::ROLE_ADMIN);
        $this->service(EntityManagerInterface::class)->flush();

        return $user;
    }

    private function createExercise(ContentStatus $status): Exercise
    {
        $entityManager = $this->service(EntityManagerInterface::class);
        $profession = new Profession('fachinformatiker-ae', 'FIAE');
        $topic = new Topic($profession, TopicArea::School, 'lf-05', 'LF5');
        $lesson = new Lesson($topic, 'einstieg-oop', 'Einstieg OOP', 'Inhalt.', ContentStatus::Published, ContentSource::Ai);
        $exercise = new Exercise(
            $topic,
            'oop-basics',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Was ist eine Klasse?',
            'Eine Klasse ist der Bauplan für Objekte.',
            $status,
            ContentSource::Ai,
            $lesson,
        );
        $exercise->addOption('Ein Bauplan für Objekte', true, 0);
        $exercise->addOption('Eine konkrete Instanz', false, 1);

        $entityManager->persist($profession);
        $entityManager->persist($topic);
        $entityManager->persist($lesson);
        $entityManager->persist($exercise);
        $entityManager->flush();

        return $exercise;
    }

    private function findExercise(string $id): Exercise
    {
        $exercise = $this->service(ExerciseRepository::class)->findOneById($id);
        self::assertInstanceOf(Exercise::class, $exercise);

        return $exercise;
    }
}
