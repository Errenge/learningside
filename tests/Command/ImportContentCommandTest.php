<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\ImportContentCommand;
use App\Entity\Lesson;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\TopicArea;
use App\Repository\LessonRepository;
use App\Repository\ProfessionRepository;
use App\Repository\TopicRepository;
use App\Tests\Support\DatabaseKernelTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class ImportContentCommandTest extends DatabaseKernelTestCase
{
    private string $fixtureDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixtureDir = \dirname(__DIR__, 2).'/var/test-content';
        if (!is_dir($this->fixtureDir)) {
            mkdir($this->fixtureDir, 0777, true);
        }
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

    public function testImportsProfessionTopicAndLessonsAsSubmittedAiContent(): void
    {
        $file = $this->writeFixture('valid.yaml', $this->validYaml());

        $tester = new CommandTester($this->service(ImportContentCommand::class));
        self::assertSame(Command::SUCCESS, $tester->execute(['path' => $file]));

        $profession = $this->professionRepository()->findOneBySlug('fachinformatiker-ae');
        self::assertNotNull($profession);
        self::assertSame('Fachinformatiker/-in für Anwendungsentwicklung', $profession->getName());

        $topic = $this->topicRepository()->findOneByProfessionAndSlug($profession, 'lf-05');
        self::assertNotNull($topic);
        self::assertSame(TopicArea::School, $topic->getArea());
        self::assertSame(5, $topic->getLfNumber());

        $lessons = $this->lessonRepository()->findBy(['topic' => $topic], ['sortOrder' => 'ASC']);
        self::assertCount(2, $lessons);

        $first = $lessons[0];
        self::assertSame('einstieg-oop', $first->getSlug());
        self::assertSame(ContentStatus::Submitted, $first->getStatus());
        self::assertSame(ContentSource::Ai, $first->getSource());
        self::assertStringContainsString('objektorientierte', $first->getBodyMarkdown());
        self::assertNull($first->getReviewedBy());
    }

    public function testImportIsIdempotent(): void
    {
        $file = $this->writeFixture('valid.yaml', $this->validYaml());

        $this->runImport($file);
        $this->runImport($file);

        self::assertSame(1, $this->professionRepository()->count([]));
        self::assertSame(1, $this->topicRepository()->count([]));
        self::assertSame(2, $this->lessonRepository()->count([]));
    }

    public function testChangedPublishedLessonGoesBackToReview(): void
    {
        $file = $this->writeFixture('valid.yaml', $this->validYaml());
        $this->runImport($file);

        $entityManager = $this->service(EntityManagerInterface::class);
        $lesson = $this->lessonRepository()->findOneBy(['slug' => 'einstieg-oop']);
        self::assertInstanceOf(Lesson::class, $lesson);
        $lesson->setStatus(ContentStatus::Published);
        $entityManager->flush();

        $updatedYaml = str_replace('Einstieg in die OOP', 'Einstieg in die OOP (überarbeitet)', $this->validYaml());
        $this->writeFixture('valid.yaml', $updatedYaml);
        $this->runImport($file);

        $entityManager->clear();
        $reloaded = $this->lessonRepository()->findOneBy(['slug' => 'einstieg-oop']);
        self::assertInstanceOf(Lesson::class, $reloaded);

        self::assertSame(ContentStatus::Submitted, $reloaded->getStatus());
        self::assertNull($reloaded->getReviewedBy());
    }

    public function testRejectsUnknownArea(): void
    {
        $yaml = str_replace('area: school', 'area: kindergarten', $this->validYaml());
        $file = $this->writeFixture('invalid-area.yaml', $yaml);

        $tester = new CommandTester($this->service(ImportContentCommand::class));
        $exitCode = $tester->execute(['path' => $file]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('unknown area', $tester->getDisplay());
    }

    public function testRejectsLessonWithoutBody(): void
    {
        $yaml = str_replace("    body: |\n      Einstieg in die objektorientierte Programmierung.\n", '', $this->validYaml());
        $file = $this->writeFixture('invalid-lesson.yaml', $yaml);

        $tester = new CommandTester($this->service(ImportContentCommand::class));
        $exitCode = $tester->execute(['path' => $file]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('body', $tester->getDisplay());
    }

    public function testRejectsMissingPath(): void
    {
        $tester = new CommandTester($this->service(ImportContentCommand::class));
        $exitCode = $tester->execute(['path' => $this->fixtureDir.'/does-not-exist']);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('does not exist', $tester->getDisplay());
    }

    public function testRejectsInvalidSlug(): void
    {
        $yaml = str_replace('einstieg-oop', 'Einstieg OOP!', $this->validYaml());
        $file = $this->writeFixture('invalid-slug.yaml', $yaml);

        $tester = new CommandTester($this->service(ImportContentCommand::class));
        $exitCode = $tester->execute(['path' => $file]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('lesson.slug', $tester->getDisplay());
        self::assertStringContainsString('must match', $tester->getDisplay());
    }

    public function testRejectsTooLongTitle(): void
    {
        $yaml = str_replace('"Einstieg in die OOP"', '"'.str_repeat('A', 201).'"', $this->validYaml());
        $file = $this->writeFixture('long-title.yaml', $yaml);

        $tester = new CommandTester($this->service(ImportContentCommand::class));
        $exitCode = $tester->execute(['path' => $file]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('lesson.title', $tester->getDisplay());
        self::assertStringContainsString('must not exceed', $tester->getDisplay());
    }

    public function testReimportWithDifferentAreaUpdatesSameTopic(): void
    {
        $file = $this->writeFixture('valid.yaml', $this->validYaml());
        $this->runImport($file);

        $this->writeFixture('valid.yaml', str_replace('area: school', 'area: company', $this->validYaml()));
        $this->runImport($file);

        self::assertSame(1, $this->topicRepository()->count([]));
        $profession = $this->professionRepository()->findOneBySlug('fachinformatiker-ae');
        self::assertNotNull($profession);
        $topic = $this->topicRepository()->findOneByProfessionAndSlug($profession, 'lf-05');
        self::assertNotNull($topic);
        self::assertSame(TopicArea::Company, $topic->getArea());
    }

    private function runImport(string $file): void
    {
        $tester = new CommandTester($this->service(ImportContentCommand::class));
        self::assertSame(Command::SUCCESS, $tester->execute(['path' => $file]));
    }

    private function writeFixture(string $name, string $content): string
    {
        $path = $this->fixtureDir.'/'.$name;
        file_put_contents($path, $content);

        return $path;
    }

    private function professionRepository(): ProfessionRepository
    {
        return $this->service(ProfessionRepository::class);
    }

    private function topicRepository(): TopicRepository
    {
        return $this->service(TopicRepository::class);
    }

    private function lessonRepository(): LessonRepository
    {
        return $this->service(LessonRepository::class);
    }

    private function validYaml(): string
    {
        return <<<'YAML'
profession:
  slug: fachinformatiker-ae
  name: Fachinformatiker/-in für Anwendungsentwicklung
  description: Testberuf

area: school

topic:
  slug: lf-05
  title: "LF5 – Software zur Verwaltung von Daten anpassen"
  lfNumber: 5

lessons:
  - slug: einstieg-oop
    title: "Einstieg in die OOP"
    body: |
      Einstieg in die objektorientierte Programmierung.
  - slug: sql-grundlagen
    title: "SQL-Grundlagen"
    sortOrder: 20
    body: |
      Zweite Lektion.
YAML;
    }
}
