<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\ImportContentCommand;
use App\Command\PublishContentCommand;
use App\Entity\Lesson;
use App\Entity\User;
use App\Enum\ContentStatus;
use App\Repository\LessonRepository;
use App\Tests\Support\DatabaseKernelTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class PublishContentCommandTest extends DatabaseKernelTestCase
{
    private string $fixtureDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixtureDir = \dirname(__DIR__, 2).'/var/test-content';

        if (!is_dir($this->fixtureDir)) {
            mkdir($this->fixtureDir, 0777, true);
        }

        $this->importLesson();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->fixtureDir.'/*.yaml') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir($this->fixtureDir)) {
            rmdir($this->fixtureDir);
        }

        parent::tearDown();
    }

    public function testPublishesSubmittedLessonWithReviewer(): void
    {
        $this->createAdmin('admin@example.com');

        $tester = new CommandTester($this->service(PublishContentCommand::class));
        $exitCode = $tester->execute([
            'topic' => 'lf-05',
            'lesson' => 'einstieg-oop',
            '--reviewer' => 'admin@example.com',
        ]);

        self::assertSame(Command::SUCCESS, $exitCode);

        $lesson = $this->findLesson();
        self::assertSame(ContentStatus::Published, $lesson->getStatus());
        self::assertNotNull($lesson->getReviewedBy());
        self::assertSame('admin@example.com', $lesson->getReviewedBy()->getEmail());
        self::assertNotNull($lesson->getReviewedAt());
    }

    public function testRejectsUnknownReviewer(): void
    {
        $tester = new CommandTester($this->service(PublishContentCommand::class));
        $exitCode = $tester->execute([
            'topic' => 'lf-05',
            'lesson' => 'einstieg-oop',
            '--reviewer' => 'nobody@example.com',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('not found', $tester->getDisplay());
    }

    public function testRejectsReviewerWithoutAdminOrModeratorRole(): void
    {
        $this->createUser('azubi@example.com', 'SicheresPasswort1!');

        $tester = new CommandTester($this->service(PublishContentCommand::class));
        $exitCode = $tester->execute([
            'topic' => 'lf-05',
            'lesson' => 'einstieg-oop',
            '--reviewer' => 'azubi@example.com',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('ROLE_ADMIN or ROLE_MODERATOR', $tester->getDisplay());
    }

    public function testRejectsDraftLesson(): void
    {
        $this->createAdmin('admin@example.com');

        $entityManager = $this->service(EntityManagerInterface::class);
        $lesson = $this->findLesson();
        $lesson->setStatus(ContentStatus::Draft);
        $entityManager->flush();

        $tester = new CommandTester($this->service(PublishContentCommand::class));
        $exitCode = $tester->execute([
            'topic' => 'lf-05',
            'lesson' => 'einstieg-oop',
            '--reviewer' => 'admin@example.com',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertSame(ContentStatus::Draft, $this->findLesson()->getStatus());
    }

    private function createAdmin(string $email): User
    {
        $user = $this->createUser($email, 'SicheresPasswort1!');
        $user->addRole(User::ROLE_ADMIN);
        $this->service(EntityManagerInterface::class)->flush();

        return $user;
    }

    private function findLesson(): Lesson
    {
        $lesson = $this->service(LessonRepository::class)->findOneBy(['slug' => 'einstieg-oop']);
        self::assertInstanceOf(Lesson::class, $lesson);

        return $lesson;
    }

    private function importLesson(): void
    {
        $yaml = <<<'YAML'
profession:
  slug: fachinformatiker-ae
  name: FIAE
area: school
topic:
  slug: lf-05
  title: LF5
  lfNumber: 5
lessons:
  - slug: einstieg-oop
    title: Einstieg in die OOP
    body: |
      Inhalt.
YAML;

        $file = $this->fixtureDir.'/publish.yaml';
        file_put_contents($file, $yaml);

        (new CommandTester($this->service(ImportContentCommand::class)))->execute(['path' => $file]);
    }
}
