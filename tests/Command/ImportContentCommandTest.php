<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\ImportContentCommand;
use App\Entity\Exercise;
use App\Entity\ExerciseRevision;
use App\Entity\Lesson;
use App\Entity\User;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\Difficulty;
use App\Enum\ExerciseType;
use App\Enum\TopicArea;
use App\Repository\ExerciseRepository;
use App\Repository\ExerciseRevisionRepository;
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

        $single = $this->exerciseRepository()->findOneByTopicAndSlug($topic, 'oop-basics');
        self::assertInstanceOf(Exercise::class, $single);
        self::assertSame($first->getId()->toRfc4122(), $single->getLesson()?->getId()->toRfc4122());
        self::assertSame(ExerciseType::McSingle, $single->getType());
        self::assertSame(Difficulty::Easy, $single->getDifficulty());
        self::assertSame('Was ist eine Klasse?', $single->getQuestionMarkdown());
        self::assertSame('Eine Klasse ist der Bauplan für Objekte.', $single->getExplanationMarkdown());
        self::assertSame(ContentStatus::Submitted, $single->getStatus());
        self::assertSame(ContentSource::Ai, $single->getSource());
        self::assertNull($single->getCreatedBy());
        self::assertNull($single->getReviewedBy());

        $singleOptions = array_values($single->getOptions()->toArray());
        self::assertCount(2, $singleOptions);
        self::assertSame('Ein Bauplan für Objekte', $singleOptions[0]->getText());
        self::assertTrue($singleOptions[0]->isCorrect());
        self::assertSame(0, $singleOptions[0]->getSortOrder());
        self::assertSame('Eine konkrete Instanz', $singleOptions[1]->getText());
        self::assertFalse($singleOptions[1]->isCorrect());
        self::assertSame(1, $singleOptions[1]->getSortOrder());

        $multiple = $this->exerciseRepository()->findOneByTopicAndSlug($topic, 'oop-principles');
        self::assertInstanceOf(Exercise::class, $multiple);
        self::assertSame(ExerciseType::McMultiple, $multiple->getType());
        self::assertSame(Difficulty::Medium, $multiple->getDifficulty());
        self::assertCount(3, $multiple->getOptions());

        $initialRevision = $this->revisionRepository()->findLatestForExercise($single);
        self::assertInstanceOf(ExerciseRevision::class, $initialRevision);
        self::assertSame(1, $initialRevision->getVersionNumber());
        self::assertSame(ContentStatus::Submitted, $initialRevision->getStatus());
        self::assertSame('oop-basics', $initialRevision->getSlug());
        self::assertCount(2, $initialRevision->getOptions());
    }

    public function testImportIsIdempotent(): void
    {
        $file = $this->writeFixture('valid.yaml', $this->validYaml());

        $this->runImport($file);
        $em = $this->service(EntityManagerInterface::class);
        $topic = $this->topicRepository()->findOneBySlug('lf-05');
        self::assertNotNull($topic);
        $exercise = $this->exerciseRepository()->findOneByTopicAndSlug($topic, 'oop-basics');
        self::assertInstanceOf(Exercise::class, $exercise);
        $optionIds = $this->optionIds($exercise);

        $this->runImport($file);
        $em->clear();

        self::assertSame(1, $this->professionRepository()->count([]));
        self::assertSame(1, $this->topicRepository()->count([]));
        self::assertSame(2, $this->lessonRepository()->count([]));
        self::assertSame(2, $this->exerciseRepository()->count([]));

        $topic = $this->topicRepository()->findOneBySlug('lf-05');
        self::assertNotNull($topic);
        $reloadedExercise = $this->exerciseRepository()->findOneByTopicAndSlug($topic, 'oop-basics');
        self::assertInstanceOf(Exercise::class, $reloadedExercise);
        self::assertSame($optionIds, $this->optionIds($reloadedExercise));
        self::assertCount(2, $reloadedExercise->getOptions());
    }

    public function testChangedPublishedExerciseStagesPendingRevisionAndKeepsLiveVersion(): void
    {
        $file = $this->writeFixture('valid.yaml', $this->validYaml());
        $this->runImport($file);

        $em = $this->service(EntityManagerInterface::class);
        $admin = $this->createUser('admin@example.com', 'SicheresPasswort1!');
        $admin->addRole(User::ROLE_ADMIN);
        $topic = $this->topicRepository()->findOneBySlug('lf-05');
        self::assertNotNull($topic);
        $exercise = $this->exerciseRepository()->findOneByTopicAndSlug($topic, 'oop-basics');
        self::assertInstanceOf(Exercise::class, $exercise);
        $exercise->setStatus(ContentStatus::Published);
        $exercise->setReviewedBy($admin);
        $exercise->setReviewedAt(new \DateTimeImmutable('2026-01-01'));
        $exercise->setReviewNote('Old note');
        $initialRevision = $this->revisionRepository()->findLatestForExercise($exercise);
        self::assertInstanceOf(ExerciseRevision::class, $initialRevision);
        $initialRevision->setStatus(ContentStatus::Published);
        $initialRevision->setReviewedBy($admin);
        $initialRevision->setReviewedAt(new \DateTimeImmutable('2026-01-01'));
        $em->flush();

        $updated = str_replace(
            ['Was ist eine Klasse?', 'Eine Klasse ist der Bauplan für Objekte.', 'Ein Bauplan für Objekte'],
            ['Was ist eine Klasse in der OOP?', 'Erklärung neu.', 'Ein Bauplan für Objekte (neu)'],
            $this->validYaml(),
        );
        $this->writeFixture('valid.yaml', $updated);
        $this->runImport($file);

        $em->clear();
        $reloaded = $this->exerciseRepository()->findOneBy(['slug' => 'oop-basics']);
        self::assertInstanceOf(Exercise::class, $reloaded);
        // The live exercise keeps the old published content until approval.
        self::assertSame(ContentStatus::Published, $reloaded->getStatus());
        self::assertSame($admin->getId()->toRfc4122(), $reloaded->getReviewedBy()?->getId()->toRfc4122());
        self::assertSame('2026-01-01', $reloaded->getReviewedAt()?->format('Y-m-d'));
        self::assertSame('Old note', $reloaded->getReviewNote());
        self::assertSame('Was ist eine Klasse?', $reloaded->getQuestionMarkdown());
        $liveOptions = array_values($reloaded->getOptions()->toArray());
        self::assertSame('Ein Bauplan für Objekte', $liveOptions[0]->getText());

        $pending = $this->revisionRepository()->findPendingForExercise($reloaded);
        self::assertInstanceOf(ExerciseRevision::class, $pending);
        self::assertSame(2, $pending->getVersionNumber());
        self::assertSame(ContentStatus::Submitted, $pending->getStatus());
        self::assertSame('Was ist eine Klasse in der OOP?', $pending->getQuestionMarkdown());
        self::assertSame('Erklärung neu.', $pending->getExplanationMarkdown());
        self::assertSame('Ein Bauplan für Objekte (neu)', $pending->getOptions()[0]['text']);
        self::assertCount(2, $this->revisionRepository()->findHistory($reloaded));

        // Re-importing the same change updates the same pending revision.
        $this->runImport($file);
        $em->clear();
        $reloaded = $this->exerciseRepository()->findOneBy(['slug' => 'oop-basics']);
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertCount(2, $this->revisionRepository()->findHistory($reloaded));
    }

    public function testRevertingPendingChangeToLiveContentCancelsIt(): void
    {
        $file = $this->writeFixture('valid.yaml', $this->validYaml());
        $this->runImport($file);
        $em = $this->service(EntityManagerInterface::class);
        $topic = $this->topicRepository()->findOneBySlug('lf-05');
        self::assertNotNull($topic);
        $exercise = $this->exerciseRepository()->findOneByTopicAndSlug($topic, 'oop-basics');
        self::assertInstanceOf(Exercise::class, $exercise);
        $exercise->setStatus(ContentStatus::Published);
        $revision = $this->revisionRepository()->findLatestForExercise($exercise);
        self::assertInstanceOf(ExerciseRevision::class, $revision);
        $revision->setStatus(ContentStatus::Published);
        $em->flush();

        $changed = $this->writeFixture('valid.yaml', str_replace('Was ist eine Klasse?', 'Was ist eine Klasse in der OOP?', $this->validYaml()));
        $this->runImport($changed);
        self::assertCount(2, $this->revisionRepository()->findHistory($exercise));

        $this->writeFixture('valid.yaml', $this->validYaml());
        $this->runImport($file);
        $em->clear();

        $reloaded = $this->exerciseRepository()->findOneBy(['slug' => 'oop-basics']);
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertNull($this->revisionRepository()->findPendingForExercise($reloaded));
        self::assertCount(1, $this->revisionRepository()->findHistory($reloaded));
    }

    public function testRejectsExerciseWithUnknownType(): void
    {
        $yaml = str_replace('type: mc_single', 'type: essay', $this->validYaml());
        $file = $this->writeFixture('unknown-type.yaml', $yaml);

        $tester = new CommandTester($this->service(ImportContentCommand::class));
        $exitCode = $tester->execute(['path' => $file]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('unknown type', $tester->getDisplay());
        self::assertSame(0, $this->exerciseRepository()->count([]));
    }

    public function testRejectsExerciseWithoutExplanation(): void
    {
        $yaml = str_replace("        explanation: \"Eine Klasse ist der Bauplan für Objekte.\"\n", '', $this->validYaml());
        $file = $this->writeFixture('missing-explanation.yaml', $yaml);

        $tester = new CommandTester($this->service(ImportContentCommand::class));
        $exitCode = $tester->execute(['path' => $file]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('explanation', $tester->getDisplay());
        self::assertSame(0, $this->exerciseRepository()->count([]));
    }

    public function testRejectsSingleChoiceWithMultipleCorrectOptions(): void
    {
        $yaml = str_replace(
            "          - text: \"Eine konkrete Instanz\"\n            correct: false",
            "          - text: \"Eine konkrete Instanz\"\n            correct: true",
            $this->validYaml(),
        );
        $file = $this->writeFixture('single-two-correct.yaml', $yaml);

        $tester = new CommandTester($this->service(ImportContentCommand::class));
        $exitCode = $tester->execute(['path' => $file]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('exactly one correct option', $tester->getDisplay());
        self::assertSame(0, $this->exerciseRepository()->count([]));
    }

    public function testUnchangedPublishedExerciseStaysPublishedAndKeepsReviewer(): void
    {
        $file = $this->writeFixture('valid.yaml', $this->validYaml());
        $this->runImport($file);

        $em = $this->service(EntityManagerInterface::class);
        $admin = $this->createUser('admin@example.com', 'SicheresPasswort1!');
        $admin->addRole(User::ROLE_ADMIN);
        $topic = $this->topicRepository()->findOneBySlug('lf-05');
        self::assertNotNull($topic);
        $exercise = $this->exerciseRepository()->findOneByTopicAndSlug($topic, 'oop-basics');
        self::assertInstanceOf(Exercise::class, $exercise);
        $reviewedAt = new \DateTimeImmutable('2026-01-01');
        $exercise->setStatus(ContentStatus::Published);
        $exercise->setReviewedBy($admin);
        $exercise->setReviewedAt($reviewedAt);
        $exercise->setReviewNote('Keep me');
        $revision = $this->revisionRepository()->findLatestForExercise($exercise);
        self::assertInstanceOf(ExerciseRevision::class, $revision);
        $revision->setStatus(ContentStatus::Published);
        $revision->setReviewedBy($admin);
        $revision->setReviewedAt($reviewedAt);
        $em->flush();

        $this->runImport($file);
        $em->clear();

        $reloaded = $this->exerciseRepository()->findOneBy(['slug' => 'oop-basics']);
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame(ContentStatus::Published, $reloaded->getStatus());
        self::assertSame($admin->getId()->toRfc4122(), $reloaded->getReviewedBy()?->getId()->toRfc4122());
        self::assertSame('2026-01-01', $reloaded->getReviewedAt()?->format('Y-m-d'));
        self::assertSame('Keep me', $reloaded->getReviewNote());
        self::assertNull($this->revisionRepository()->findPendingForExercise($reloaded));
    }

    public function testRejectsDuplicateExerciseSlugInSameImport(): void
    {
        $yaml = str_replace('      - slug: oop-principles', '      - slug: oop-basics', $this->validYaml());
        $file = $this->writeFixture('duplicate-exercise.yaml', $yaml);

        $tester = new CommandTester($this->service(ImportContentCommand::class));
        $exitCode = $tester->execute(['path' => $file]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('duplicate exercise slug', $tester->getDisplay());
        self::assertStringContainsString('oop-basics', $tester->getDisplay());
        self::assertSame(0, $this->exerciseRepository()->count([]));
    }

    public function testRejectsExerciseSlugThatExistsInAnotherLesson(): void
    {
        $file = $this->writeFixture('valid.yaml', $this->validYaml());
        $this->runImport($file);

        $yaml = str_replace('slug: einstieg-oop', 'slug: andere-lektion', $this->validYaml());
        $otherFile = $this->writeFixture('other-lesson.yaml', $yaml);

        $tester = new CommandTester($this->service(ImportContentCommand::class));
        $exitCode = $tester->execute(['path' => $otherFile]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('exists in another lesson', $tester->getDisplay());
        self::assertSame(2, $this->exerciseRepository()->count([]));
    }

    public function testRejectsExerciseWithInvalidDifficulty(): void
    {
        $yaml = str_replace('difficulty: easy', 'difficulty: expert', $this->validYaml());
        $file = $this->writeFixture('invalid-difficulty.yaml', $yaml);

        $tester = new CommandTester($this->service(ImportContentCommand::class));
        $exitCode = $tester->execute(['path' => $file]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('unknown difficulty', $tester->getDisplay());
        self::assertSame(0, $this->exerciseRepository()->count([]));
    }

    public function testRejectsExerciseWithoutCorrectOption(): void
    {
        $yaml = str_replace('correct: true', 'correct: false', $this->validYaml());
        $file = $this->writeFixture('no-correct-option.yaml', $yaml);

        $tester = new CommandTester($this->service(ImportContentCommand::class));
        $exitCode = $tester->execute(['path' => $file]);

        self::assertSame(Command::FAILURE, $exitCode);
        $display = preg_replace('/\s+/', ' ', $tester->getDisplay()) ?? $tester->getDisplay();
        self::assertStringContainsString('at least one correct option', $display);
        self::assertSame(0, $this->exerciseRepository()->count([]));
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

    private function exerciseRepository(): ExerciseRepository
    {
        return $this->service(ExerciseRepository::class);
    }

    private function revisionRepository(): ExerciseRevisionRepository
    {
        return $this->service(ExerciseRevisionRepository::class);
    }

    public function testImportsFreetextExerciseAndStagesSampleSolutionChange(): void
    {
        $file = $this->writeFixture('freetext.yaml', $this->freetextYaml());

        $tester = new CommandTester($this->service(ImportContentCommand::class));
        self::assertSame(Command::SUCCESS, $tester->execute(['path' => $file]));

        $topic = $this->topicRepository()->findOneBySlug('lf-05');
        self::assertNotNull($topic);
        $exercise = $this->exerciseRepository()->findOneByTopicAndSlug($topic, 'freetext-oop');
        self::assertInstanceOf(Exercise::class, $exercise);
        self::assertSame(ExerciseType::Freetext, $exercise->getType());
        self::assertSame('Sample solution.', $exercise->getSampleSolutionMarkdown());
        self::assertCount(0, $exercise->getOptions());
        $revision = $this->revisionRepository()->findLatestForExercise($exercise);
        self::assertInstanceOf(ExerciseRevision::class, $revision);
        self::assertSame('Sample solution.', $revision->getSampleSolutionMarkdown());

        $em = $this->service(EntityManagerInterface::class);
        $admin = $this->createUser('admin@example.com', 'SicheresPasswort1!');
        $admin->addRole(User::ROLE_ADMIN);
        $exercise->setStatus(ContentStatus::Published);
        $exercise->setReviewedBy($admin);
        $exercise->setReviewedAt(new \DateTimeImmutable('2026-01-01'));
        $revision->setStatus(ContentStatus::Published);
        $revision->setReviewedBy($admin);
        $revision->setReviewedAt(new \DateTimeImmutable('2026-01-01'));
        $em->flush();

        $this->writeFixture('freetext.yaml', str_replace('Sample solution.', 'Updated sample solution.', $this->freetextYaml()));
        self::assertSame(Command::SUCCESS, $tester->execute(['path' => $file]));

        $em->clear();
        $reloaded = $this->exerciseRepository()->findOneBy(['slug' => 'freetext-oop']);
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame('Sample solution.', $reloaded->getSampleSolutionMarkdown());
        $pending = $this->revisionRepository()->findPendingForExercise($reloaded);
        self::assertInstanceOf(ExerciseRevision::class, $pending);
        self::assertSame('Updated sample solution.', $pending->getSampleSolutionMarkdown());
    }

    public function testImportSwitchFromMcToFreetextStagesPendingRevision(): void
    {
        $file = $this->writeFixture('valid.yaml', $this->validYaml());
        $this->runImport($file);
        $em = $this->service(EntityManagerInterface::class);
        $admin = $this->createUser('admin@example.com', 'SicheresPasswort1!');
        $admin->addRole(User::ROLE_ADMIN);
        $topic = $this->topicRepository()->findOneBySlug('lf-05');
        self::assertNotNull($topic);
        $exercise = $this->exerciseRepository()->findOneByTopicAndSlug($topic, 'oop-basics');
        self::assertInstanceOf(Exercise::class, $exercise);
        $exercise->setStatus(ContentStatus::Published);
        $exercise->setReviewedBy($admin);
        $exercise->setReviewedAt(new \DateTimeImmutable('2026-01-01'));
        $initialRevision = $this->revisionRepository()->findLatestForExercise($exercise);
        self::assertInstanceOf(ExerciseRevision::class, $initialRevision);
        $initialRevision->setStatus(ContentStatus::Published);
        $initialRevision->setReviewedBy($admin);
        $initialRevision->setReviewedAt(new \DateTimeImmutable('2026-01-01'));
        $em->flush();

        $freetextYaml = str_replace('freetext-oop', 'oop-basics', $this->freetextYaml());
        $this->writeFixture('freetext.yaml', $freetextYaml);
        $tester = new CommandTester($this->service(ImportContentCommand::class));
        self::assertSame(Command::SUCCESS, $tester->execute(['path' => $this->fixtureDir.'/freetext.yaml']));

        $em->clear();
        $reloaded = $this->exerciseRepository()->findOneBy(['slug' => 'oop-basics']);
        self::assertInstanceOf(Exercise::class, $reloaded);
        self::assertSame(ContentStatus::Published, $reloaded->getStatus());
        self::assertSame(ExerciseType::McSingle, $reloaded->getType());
        self::assertCount(2, $reloaded->getOptions());
        $pending = $this->revisionRepository()->findPendingForExercise($reloaded);
        self::assertInstanceOf(ExerciseRevision::class, $pending);
        self::assertSame(ExerciseType::Freetext, $pending->getType());
        self::assertSame('Sample solution.', $pending->getSampleSolutionMarkdown());
        self::assertCount(0, $pending->getOptions());
    }

    public function testImportRejectsFreetextExerciseWithoutSampleSolution(): void
    {
        $yaml = preg_replace('/^[ \t]*sampleSolution:.*$/m', '', $this->freetextYaml());
        self::assertIsString($yaml);
        $file = $this->writeFixture('invalid-freetext.yaml', $yaml);

        $tester = new CommandTester($this->service(ImportContentCommand::class));
        self::assertSame(Command::FAILURE, $tester->execute(['path' => $file]));
        self::assertStringContainsString('sampleSolution', $tester->getDisplay());
        self::assertSame(0, $this->exerciseRepository()->count([]));
    }

    public function testImportsFlashcardExerciseWithoutOptions(): void
    {
        $yaml = <<<'YAML'
profession:
  slug: fachinformatiker-ae
  name: Fachinformatiker/-in für Anwendungsentwicklung

area: school

topic:
  slug: lf-05
  title: "LF5 - Software zur Verwaltung von Daten anpassen"

lessons:
  - slug: einstieg-oop
    title: "Einstieg in die OOP"
    body: |
      Einstieg in die objektorientierte Programmierung.
    exercises:
      - slug: flashcard-oop
        type: flashcard
        difficulty: easy
        question: "Was ist eine Klasse?"
        explanation: "Eine Klasse ist der Bauplan für Objekte."
YAML;
        $file = $this->writeFixture('flashcard.yaml', $yaml);
        $tester = new CommandTester($this->service(ImportContentCommand::class));
        self::assertSame(Command::SUCCESS, $tester->execute(['path' => $file]));

        $topic = $this->topicRepository()->findOneBySlug('lf-05');
        self::assertNotNull($topic);
        $exercise = $this->exerciseRepository()->findOneByTopicAndSlug($topic, 'flashcard-oop');
        self::assertInstanceOf(Exercise::class, $exercise);
        self::assertSame(ExerciseType::Flashcard, $exercise->getType());
        self::assertSame('Was ist eine Klasse?', $exercise->getQuestionMarkdown());
        self::assertSame('Eine Klasse ist der Bauplan für Objekte.', $exercise->getExplanationMarkdown());
        self::assertNull($exercise->getSampleSolutionMarkdown());
        self::assertCount(0, $exercise->getOptions());
    }

    private function freetextYaml(): string
    {
        return <<<'YAML'
profession:
  slug: fachinformatiker-ae
  name: Fachinformatiker/-in für Anwendungsentwicklung

area: school

topic:
  slug: lf-05
  title: "LF5 - Software zur Verwaltung von Daten anpassen"

lessons:
  - slug: einstieg-oop
    title: "Einstieg in die OOP"
    body: |
      Einstieg in die objektorientierte Programmierung.
    exercises:
      - slug: freetext-oop
        type: freetext
        difficulty: medium
        question: "Erkläre Klasse und Objekt."
        explanation: "Klassen beschreiben Baupläne, Objekte sind Instanzen."
        sampleSolution: "Sample solution."
YAML;
    }

    /**
     * @return list<string>
     */
    private function optionIds(Exercise $exercise): array
    {
        $ids = [];

        foreach ($exercise->getOptions() as $option) {
            $ids[] = $option->getId()->toRfc4122();
        }

        return $ids;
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
    exercises:
      - slug: oop-basics
        type: mc_single
        difficulty: easy
        question: "Was ist eine Klasse?"
        explanation: "Eine Klasse ist der Bauplan für Objekte."
        options:
          - text: "Ein Bauplan für Objekte"
            correct: true
          - text: "Eine konkrete Instanz"
            correct: false
      - slug: oop-principles
        type: mc_multiple
        difficulty: medium
        question: "Welche Aussagen zur OOP stimmen?"
        explanation: "Kapselung schützt den Zustand; Vererbung teilt Verhalten."
        options:
          - text: "Kapselung schützt den internen Zustand."
            correct: true
          - text: "Vererbung teilt Verhalten zwischen Klassen."
            correct: true
          - text: "Jede Klasse ist automatisch ein Objekt."
            correct: false
  - slug: sql-grundlagen
    title: "SQL-Grundlagen"
    sortOrder: 20
    body: |
      Zweite Lektion.
YAML;
    }
}
