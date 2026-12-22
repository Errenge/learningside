<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\PromoteExerciseRevisionCommand;
use App\Command\RejectExerciseCommand;
use App\Command\RevertExerciseCommand;
use App\Command\ShowExerciseHistoryCommand;
use App\Entity\Exercise;
use App\Entity\ExerciseRevision;
use App\Entity\Lesson;
use App\Entity\Profession;
use App\Entity\Topic;
use App\Entity\User;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\Difficulty;
use App\Enum\ExerciseType;
use App\Enum\TopicArea;
use App\Repository\ExerciseRepository;
use App\Repository\ExerciseRevisionRepository;
use App\Service\ContentWorkflow;
use App\Service\ExerciseRevisionService;
use App\Tests\Support\DatabaseKernelTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class ExerciseRevisionCommandsTest extends DatabaseKernelTestCase
{
    public function testRejectCommandRejectsPendingChangeAndKeepsPublishedVersion(): void
    {
        $admin = $this->createAdmin();
        $exercise = $this->createExercise(ContentStatus::Published);
        $service = $this->service(ExerciseRevisionService::class);
        $service->ensurePublishedRevision($exercise);
        $service->stagePublishedChange(
            $exercise,
            'oop-basics',
            ExerciseType::McSingle,
            Difficulty::Medium,
            'Geänderte Frage?',
            'Geänderte Erklärung.',
            [['text' => 'Neu richtig', 'isCorrect' => true], ['text' => 'Neu falsch', 'isCorrect' => false]],
            ContentSource::Ai,
        );
        $this->service(EntityManagerInterface::class)->flush();
        $exerciseId = $exercise->getId()->toRfc4122();

        $tester = new CommandTester($this->service(RejectExerciseCommand::class));
        $exitCode = $tester->execute([
            'topic' => 'lf-05',
            'exercise' => 'oop-basics',
            '--reviewer' => 'admin@example.com',
            '--reason' => '  Bitte präzisieren.  ',
        ]);

        self::assertSame(Command::SUCCESS, $exitCode);

        $this->service(EntityManagerInterface::class)->clear();
        $reloaded = $this->service(ExerciseRepository::class)->findOneById($exerciseId);
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame(ContentStatus::Published, $reloaded->getStatus());
        self::assertSame('Was ist eine Klasse?', $reloaded->getQuestionMarkdown());
        self::assertNull($this->service(ExerciseRevisionRepository::class)->findPendingForExercise($reloaded));

        $history = $this->service(ExerciseRevisionRepository::class)->findHistory($reloaded);
        self::assertCount(2, $history);
        self::assertSame(ContentStatus::Rejected, $history[0]->getStatus());
        self::assertSame('Bitte präzisieren.', $history[0]->getReviewNote());
        self::assertSame($admin->getEmail(), $history[0]->getReviewedBy()?->getEmail());
        self::assertSame(ContentStatus::Published, $history[1]->getStatus());
    }

    public function testRejectCommandRejectsSubmittedExerciseAndRevision(): void
    {
        $this->createAdmin();
        $exercise = $this->createExercise(ContentStatus::Submitted);
        $this->service(ExerciseRevisionService::class)->recordInitialRevision($exercise);
        $this->service(EntityManagerInterface::class)->flush();

        $tester = new CommandTester($this->service(RejectExerciseCommand::class));
        $exitCode = $tester->execute([
            'topic' => 'lf-05',
            'exercise' => 'oop-basics',
            '--reviewer' => 'admin@example.com',
            '--reason' => 'Fachlich falsch.',
        ]);

        self::assertSame(Command::SUCCESS, $exitCode);
        $this->service(EntityManagerInterface::class)->clear();
        $reloaded = $this->service(ExerciseRepository::class)->findOneById($exercise->getId()->toRfc4122());
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame(ContentStatus::Rejected, $reloaded->getStatus());
        self::assertSame('Fachlich falsch.', $reloaded->getReviewNote());
        $history = $this->service(ExerciseRevisionRepository::class)->findHistory($reloaded);
        self::assertSame(ContentStatus::Rejected, $history[0]->getStatus());
        self::assertSame('Fachlich falsch.', $history[0]->getReviewNote());
    }

    public function testRejectCommandRequiresReasonAndReviewerRole(): void
    {
        $this->createExercise(ContentStatus::Submitted);
        $this->createAdmin();

        $tester = new CommandTester($this->service(RejectExerciseCommand::class));
        self::assertSame(Command::FAILURE, $tester->execute([
            'topic' => 'lf-05',
            'exercise' => 'oop-basics',
            '--reviewer' => 'admin@example.com',
        ]));
        self::assertStringContainsString('--reason', $tester->getDisplay());

        $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $tester = new CommandTester($this->service(RejectExerciseCommand::class));
        self::assertSame(Command::FAILURE, $tester->execute([
            'topic' => 'lf-05',
            'exercise' => 'oop-basics',
            '--reviewer' => 'azubi@example.com',
            '--reason' => 'Grund.',
        ]));
        self::assertStringContainsString('ROLE_ADMIN or ROLE_MODERATOR', $tester->getDisplay());
    }

    public function testHistoryCommandShowsVersionsAndReviewNotes(): void
    {
        $admin = $this->createAdmin();
        $exercise = $this->createExercise(ContentStatus::Published);
        $service = $this->service(ExerciseRevisionService::class);
        $service->ensurePublishedRevision($exercise);
        $pending = $service->stagePublishedChange(
            $exercise,
            'oop-basics',
            ExerciseType::McSingle,
            Difficulty::Medium,
            'Geänderte Frage?',
            'Geänderte Erklärung.',
            [['text' => 'Neu richtig', 'isCorrect' => true], ['text' => 'Neu falsch', 'isCorrect' => false]],
            ContentSource::Ai,
        );
        self::assertInstanceOf(ExerciseRevision::class, $pending);
        $pending->setStatus(ContentStatus::Rejected);
        $pending->setReviewedBy($admin);
        $pending->setReviewedAt(new \DateTimeImmutable());
        $pending->setReviewNote('Bitte prüfen.');
        $this->service(EntityManagerInterface::class)->flush();

        $tester = new CommandTester($this->service(ShowExerciseHistoryCommand::class));
        $exitCode = $tester->execute(['topic' => 'lf-05', 'exercise' => 'oop-basics']);

        self::assertSame(Command::SUCCESS, $exitCode);
        $display = $tester->getDisplay();
        self::assertStringContainsString('Version', $display);
        self::assertStringContainsString('rejected', $display);
        self::assertStringContainsString('published', $display);
        self::assertStringContainsString('admin@example.com', $display);
        self::assertStringContainsString('Bitte prüfen.', $display);
    }

    public function testRevertCommandStagesOldRevisionWithoutChangingLiveVersion(): void
    {
        $admin = $this->createAdmin();
        $exercise = $this->createExercise(ContentStatus::Published);
        $exerciseId = $exercise->getId()->toRfc4122();
        $service = $this->service(ExerciseRevisionService::class);
        $workflow = $this->service(ContentWorkflow::class);
        $service->ensurePublishedRevision($exercise);
        $change = $service->stagePublishedChange(
            $exercise,
            'oop-basics',
            ExerciseType::McSingle,
            Difficulty::Medium,
            'Geänderte Frage?',
            'Geänderte Erklärung.',
            [['text' => 'Neu richtig', 'isCorrect' => true], ['text' => 'Neu falsch', 'isCorrect' => false]],
            ContentSource::Ai,
        );
        self::assertInstanceOf(ExerciseRevision::class, $change);
        $workflow->publishExerciseRevision($exercise, $change, $admin);
        $this->service(EntityManagerInterface::class)->flush();

        $tester = new CommandTester($this->service(RevertExerciseCommand::class));
        $exitCode = $tester->execute(['topic' => 'lf-05', 'exercise' => 'oop-basics', 'version' => '1']);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('staged as a pending change', $tester->getDisplay());

        $this->service(EntityManagerInterface::class)->clear();
        $reloaded = $this->service(ExerciseRepository::class)->findOneById($exerciseId);
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame('Geänderte Frage?', $reloaded->getQuestionMarkdown());
        $pending = $this->service(ExerciseRevisionRepository::class)->findPendingForExercise($reloaded);
        self::assertInstanceOf(ExerciseRevision::class, $pending);
        self::assertSame(3, $pending->getVersionNumber());
        self::assertSame('Was ist eine Klasse?', $pending->getQuestionMarkdown());
    }

    public function testRevertCommandRejectsUnknownVersion(): void
    {
        $this->createExercise(ContentStatus::Published);

        $tester = new CommandTester($this->service(RevertExerciseCommand::class));
        $exitCode = $tester->execute(['topic' => 'lf-05', 'exercise' => 'oop-basics', 'version' => '99']);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('Revision 99 not found', $tester->getDisplay());
    }

    public function testPromoteCommandRequiresPendingRevision(): void
    {
        $this->createAdmin();
        $exercise = $this->createExercise(ContentStatus::Published);
        $this->service(ExerciseRevisionService::class)->ensurePublishedRevision($exercise);
        $this->service(EntityManagerInterface::class)->flush();

        $tester = new CommandTester($this->service(PromoteExerciseRevisionCommand::class));
        $exitCode = $tester->execute([
            'topic' => 'lf-05',
            'exercise' => 'oop-basics',
            'new-slug' => 'fresh-task',
            '--reviewer' => 'admin@example.com',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('No pending revision', $tester->getDisplay());
    }

    public function testPromoteCommandRejectsTakenSlugInvalidSlugAndWrongRole(): void
    {
        $this->createAdmin();
        $exercise = $this->createExercise(ContentStatus::Published);
        $service = $this->service(ExerciseRevisionService::class);
        $service->ensurePublishedRevision($exercise);
        $pending = $service->stagePublishedChange(
            $exercise,
            'oop-basics',
            ExerciseType::McSingle,
            Difficulty::Medium,
            'Neue Aufgabe?',
            'Neue Erklärung.',
            [['text' => 'Neu richtig', 'isCorrect' => true], ['text' => 'Neu falsch', 'isCorrect' => false]],
            ContentSource::Ai,
        );
        self::assertInstanceOf(ExerciseRevision::class, $pending);

        $em = $this->service(EntityManagerInterface::class);
        $other = new Exercise(
            $exercise->getTopic(),
            'taken-slug',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Andere?',
            'Andere Erklärung.',
            ContentStatus::Draft,
            ContentSource::Human,
            $exercise->getLesson(),
        );
        $em->persist($other);
        $em->flush();

        $tester = new CommandTester($this->service(PromoteExerciseRevisionCommand::class));
        self::assertSame(Command::FAILURE, $tester->execute([
            'topic' => 'lf-05',
            'exercise' => 'oop-basics',
            'new-slug' => 'taken-slug',
            '--reviewer' => 'admin@example.com',
        ]));
        self::assertStringContainsString('already exists', $tester->getDisplay());

        $tester = new CommandTester($this->service(PromoteExerciseRevisionCommand::class));
        self::assertSame(Command::FAILURE, $tester->execute([
            'topic' => 'lf-05',
            'exercise' => 'oop-basics',
            'new-slug' => 'Invalid Slug',
            '--reviewer' => 'admin@example.com',
        ]));
        self::assertStringContainsString('slug must match', $tester->getDisplay());

        $this->createUser('azubi@example.com', 'SicheresPasswort1!');
        $tester = new CommandTester($this->service(PromoteExerciseRevisionCommand::class));
        self::assertSame(Command::FAILURE, $tester->execute([
            'topic' => 'lf-05',
            'exercise' => 'oop-basics',
            'new-slug' => 'fresh-task',
            '--reviewer' => 'azubi@example.com',
        ]));
        self::assertStringContainsString('ROLE_ADMIN or ROLE_MODERATOR', $tester->getDisplay());

        self::assertNull($this->service(ExerciseRepository::class)->findOneBy(['slug' => 'fresh-task']));
    }

    public function testPromoteCommandTurnsPendingChangeIntoNewExercise(): void
    {
        $this->createAdmin();
        $exercise = $this->createExercise(ContentStatus::Published);
        $service = $this->service(ExerciseRevisionService::class);
        $service->ensurePublishedRevision($exercise);
        $pending = $service->stagePublishedChange(
            $exercise,
            'oop-basics',
            ExerciseType::McSingle,
            Difficulty::Medium,
            'Neue Aufgabe?',
            'Neue Erklärung.',
            [['text' => 'Neu richtig', 'isCorrect' => true], ['text' => 'Neu falsch', 'isCorrect' => false]],
            ContentSource::Ai,
        );
        self::assertInstanceOf(ExerciseRevision::class, $pending);
        $this->service(EntityManagerInterface::class)->flush();

        $tester = new CommandTester($this->service(PromoteExerciseRevisionCommand::class));
        $exitCode = $tester->execute([
            'topic' => 'lf-05',
            'exercise' => 'oop-basics',
            'new-slug' => 'new-task',
            '--reviewer' => 'admin@example.com',
        ]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('new-task', $tester->getDisplay());

        $this->service(EntityManagerInterface::class)->clear();
        $old = $this->service(ExerciseRepository::class)->findOneBy(['slug' => 'oop-basics']);
        self::assertInstanceOf(Exercise::class, $old);
        self::assertSame(ContentStatus::Published, $old->getStatus());
        self::assertSame('Was ist eine Klasse?', $old->getQuestionMarkdown());
        self::assertNull($this->service(ExerciseRevisionRepository::class)->findPendingForExercise($old));

        $new = $this->service(ExerciseRepository::class)->findOneBy(['slug' => 'new-task']);
        self::assertInstanceOf(Exercise::class, $new);
        self::assertSame(ContentStatus::Submitted, $new->getStatus());
        self::assertSame('Neue Aufgabe?', $new->getQuestionMarkdown());
        self::assertSame(1, $this->service(ExerciseRevisionRepository::class)->findHistory($new)[0]->getVersionNumber());

        $oldHistory = $this->service(ExerciseRevisionRepository::class)->findHistory($old);
        self::assertCount(2, $oldHistory);
        self::assertSame(ContentStatus::Archived, $oldHistory[0]->getStatus());
        self::assertSame(ContentStatus::Published, $oldHistory[1]->getStatus());
    }

    private function createAdmin(): User
    {
        $user = $this->createUser('admin@example.com', 'SicheresPasswort1!');
        $user->addRole(User::ROLE_ADMIN);
        $this->service(EntityManagerInterface::class)->flush();

        return $user;
    }

    private function createExercise(ContentStatus $status): Exercise
    {
        $em = $this->service(EntityManagerInterface::class);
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

        $em->persist($profession);
        $em->persist($topic);
        $em->persist($lesson);
        $em->persist($exercise);
        $em->flush();

        return $exercise;
    }
}
