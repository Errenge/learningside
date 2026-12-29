<?php

declare(strict_types=1);

namespace App\Tests\Dev;

use App\Command\SeedDemoDataCommand;
use App\Dev\DemoExerciseSeeder;
use App\Entity\Exercise;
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
use App\Repository\TopicRepository;
use App\Repository\UserRepository;
use App\Service\ContentWorkflow;
use App\Tests\Support\DatabaseKernelTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class DemoExerciseSeederTest extends DatabaseKernelTestCase
{
    public function testSeedingCreatesExampleForEveryExerciseScenario(): void
    {
        $tester = new CommandTester($this->service(SeedDemoDataCommand::class));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('demo exercise scenario(s) seeded', $tester->getDisplay());

        $entityManager = $this->service(EntityManagerInterface::class);
        $entityManager->clear();

        $topic = $this->service(TopicRepository::class)->findOneBySlug('lf-05');
        self::assertInstanceOf(Topic::class, $topic);
        $exercises = $this->service(ExerciseRepository::class);
        $revisions = $this->service(ExerciseRevisionRepository::class);

        $all = $exercises->findBy(['topic' => $topic, 'slug' => DemoExerciseSeeder::SCENARIO_SLUGS]);
        self::assertCount(\count(DemoExerciseSeeder::SCENARIO_SLUGS), $all);

        $draft = $exercises->findOneByTopicAndSlug($topic, 'demo-draft');
        self::assertInstanceOf(Exercise::class, $draft);
        self::assertSame(ContentStatus::Draft, $draft->getStatus());
        self::assertNotNull($draft->getLesson());
        self::assertCount(2, $draft->getOptions());
        $history = $revisions->findHistory($draft);
        self::assertCount(1, $history);
        self::assertSame(ContentStatus::Draft, $history[0]->getStatus());

        $draftNoLesson = $exercises->findOneByTopicAndSlug($topic, 'demo-draft-no-lesson');
        self::assertInstanceOf(Exercise::class, $draftNoLesson);
        self::assertSame(ContentStatus::Draft, $draftNoLesson->getStatus());
        self::assertNull($draftNoLesson->getLesson());

        $submitted = $exercises->findOneByTopicAndSlug($topic, 'demo-submitted');
        self::assertInstanceOf(Exercise::class, $submitted);
        self::assertSame(ContentStatus::Submitted, $submitted->getStatus());
        self::assertSame(ExerciseType::McMultiple, $submitted->getType());
        self::assertCount(3, $submitted->getOptions());
        $history = $revisions->findHistory($submitted);
        self::assertCount(1, $history);
        self::assertSame(ContentStatus::Submitted, $history[0]->getStatus());

        $rejected = $exercises->findOneByTopicAndSlug($topic, 'demo-rejected');
        self::assertInstanceOf(Exercise::class, $rejected);
        self::assertSame(ContentStatus::Rejected, $rejected->getStatus());
        self::assertStringContainsString('Demo: Begründung', (string) $rejected->getReviewNote());
        self::assertNotNull($rejected->getReviewedBy());
        self::assertSame('admin@learningside.local', $rejected->getReviewedBy()->getEmail());
        $history = $revisions->findHistory($rejected);
        self::assertCount(1, $history);
        self::assertSame(ContentStatus::Rejected, $history[0]->getStatus());
        self::assertSame($rejected->getReviewNote(), $history[0]->getReviewNote());

        $published = $exercises->findOneByTopicAndSlug($topic, 'demo-published');
        self::assertInstanceOf(Exercise::class, $published);
        self::assertSame(ContentStatus::Published, $published->getStatus());
        $history = $revisions->findHistory($published);
        self::assertCount(1, $history);
        self::assertSame(ContentStatus::Published, $history[0]->getStatus());

        $pendingChange = $exercises->findOneByTopicAndSlug($topic, 'demo-pending-change');
        self::assertInstanceOf(Exercise::class, $pendingChange);
        self::assertSame(ContentStatus::Published, $pendingChange->getStatus());
        self::assertStringContainsString('Live-Fassung', $pendingChange->getQuestionMarkdown());
        $pending = $revisions->findPendingForExercise($pendingChange);
        self::assertNotNull($pending);
        self::assertSame(ContentStatus::Submitted, $pending->getStatus());
        self::assertStringContainsString('Ausstehende Änderung', $pending->getQuestionMarkdown());
        self::assertCount(2, $revisions->findHistory($pendingChange));

        $rejectedChange = $exercises->findOneByTopicAndSlug($topic, 'demo-rejected-change');
        self::assertInstanceOf(Exercise::class, $rejectedChange);
        self::assertSame(ContentStatus::Published, $rejectedChange->getStatus());
        self::assertStringContainsString('Live-Fassung', $rejectedChange->getQuestionMarkdown());
        self::assertNull($revisions->findPendingForExercise($rejectedChange));
        $history = $revisions->findHistory($rejectedChange);
        self::assertCount(2, $history);
        self::assertSame(ContentStatus::Rejected, $history[0]->getStatus());
        self::assertStringContainsString('Demo: Begründung', (string) $history[0]->getReviewNote());
        self::assertSame(ContentStatus::Published, $history[1]->getStatus());

        $versions = $exercises->findOneByTopicAndSlug($topic, 'demo-versions');
        self::assertInstanceOf(Exercise::class, $versions);
        self::assertSame(ContentStatus::Published, $versions->getStatus());
        self::assertStringContainsString('Version 2', $versions->getQuestionMarkdown());
        $history = $revisions->findHistory($versions);
        self::assertCount(2, $history);
        self::assertSame(ContentStatus::Published, $history[0]->getStatus());
        self::assertSame(ContentStatus::Published, $history[1]->getStatus());
        self::assertStringContainsString('Version 1', $history[1]->getQuestionMarkdown());

        $revertPending = $exercises->findOneByTopicAndSlug($topic, 'demo-revert-pending');
        self::assertInstanceOf(Exercise::class, $revertPending);
        self::assertSame(ContentStatus::Published, $revertPending->getStatus());
        self::assertStringContainsString('Version 2', $revertPending->getQuestionMarkdown());
        $pending = $revisions->findPendingForExercise($revertPending);
        self::assertNotNull($pending);
        self::assertSame(3, $pending->getVersionNumber());
        self::assertStringContainsString('Version 1', $pending->getQuestionMarkdown());
        self::assertCount(3, $revisions->findHistory($revertPending));

        $promoted = $exercises->findOneByTopicAndSlug($topic, 'demo-promoted');
        self::assertInstanceOf(Exercise::class, $promoted);
        self::assertSame(ContentStatus::Published, $promoted->getStatus());
        $history = $revisions->findHistory($promoted);
        self::assertCount(2, $history);
        self::assertSame(ContentStatus::Archived, $history[0]->getStatus());
        self::assertStringContainsString('demo-promoted-copy', (string) $history[0]->getReviewNote());
        self::assertSame(ContentStatus::Published, $history[1]->getStatus());

        $copy = $exercises->findOneByTopicAndSlug($topic, 'demo-promoted-copy');
        self::assertInstanceOf(Exercise::class, $copy);
        self::assertSame(ContentStatus::Submitted, $copy->getStatus());
        self::assertStringContainsString('neue Übung', $copy->getQuestionMarkdown());
        self::assertNotNull($copy->getLesson());
        self::assertSame('sql-grundlagen', $copy->getLesson()->getSlug());
        self::assertNotNull($copy->getSourceExercise());
        self::assertSame('demo-promoted', $copy->getSourceExercise()->getSlug());
        $history = $revisions->findHistory($copy);
        self::assertCount(1, $history);
        self::assertSame(ContentStatus::Submitted, $history[0]->getStatus());

        $slugChange = $exercises->findOneByTopicAndSlug($topic, 'demo-slug-change');
        self::assertInstanceOf(Exercise::class, $slugChange);
        self::assertSame(ContentStatus::Published, $slugChange->getStatus());
        self::assertSame('demo-slug-change', $slugChange->getSlug());
        $pending = $revisions->findPendingForExercise($slugChange);
        self::assertNotNull($pending);
        self::assertSame('demo-slug-change-v2', $pending->getSlug());
        self::assertCount(2, $revisions->findHistory($slugChange));
    }

    public function testSeedingIsIdempotentAndKeepsNonDemoExercisesUntouched(): void
    {
        $entityManager = $this->service(EntityManagerInterface::class);
        $profession = new Profession('fachinformatiker-ae', 'FIAE');
        $topic = new Topic($profession, TopicArea::School, 'lf-05', 'LF5');
        $lesson = new Lesson($topic, 'sql-grundlagen', 'SQL', 'Body', ContentStatus::Published, ContentSource::Human);
        $customExercise = new Exercise(
            $topic,
            'custom-exercise',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Custom question?',
            'Custom explanation.',
            ContentStatus::Draft,
            ContentSource::Human,
            $lesson,
        );
        $customExercise->addOption('Yes', true, 0);
        $customExercise->addOption('No', false, 1);
        $customDemoPrefixExercise = new Exercise(
            $topic,
            'demo-custom-exercise',
            ExerciseType::McSingle,
            Difficulty::Easy,
            'Custom demo-prefixed question?',
            'Custom explanation.',
            ContentStatus::Draft,
            ContentSource::Human,
            $lesson,
        );
        $customDemoPrefixExercise->addOption('Yes', true, 0);
        $customDemoPrefixExercise->addOption('No', false, 1);
        $entityManager->persist($profession);
        $entityManager->persist($topic);
        $entityManager->persist($lesson);
        $entityManager->persist($customExercise);
        $entityManager->persist($customDemoPrefixExercise);
        $entityManager->flush();

        $firstTester = new CommandTester($this->service(SeedDemoDataCommand::class));
        self::assertSame(Command::SUCCESS, $firstTester->execute([]));
        $secondTester = new CommandTester($this->service(SeedDemoDataCommand::class));
        self::assertSame(Command::SUCCESS, $secondTester->execute([]));
        self::assertStringContainsString('already exists', $secondTester->getDisplay());
        self::assertStringContainsString('demo exercise scenario(s) seeded', $secondTester->getDisplay());

        $entityManager->clear();
        $exercises = $this->service(ExerciseRepository::class);
        $revisions = $this->service(ExerciseRevisionRepository::class);
        $lf5Topic = $this->service(TopicRepository::class)->findOneBySlug('lf-05');
        self::assertInstanceOf(Topic::class, $lf5Topic);
        self::assertCount(\count(DemoExerciseSeeder::SCENARIO_SLUGS), $exercises->findBy(['topic' => $lf5Topic, 'slug' => DemoExerciseSeeder::SCENARIO_SLUGS]));

        $pendingChange = $exercises->findOneByTopicAndSlug($lf5Topic, 'demo-pending-change');
        self::assertInstanceOf(Exercise::class, $pendingChange);
        self::assertCount(2, $revisions->findHistory($pendingChange));

        $custom = $exercises->findOneByTopicAndSlug($lf5Topic, 'custom-exercise');
        self::assertInstanceOf(Exercise::class, $custom);
        self::assertSame('Custom question?', $custom->getQuestionMarkdown());
        self::assertSame(ContentStatus::Draft, $custom->getStatus());

        $customDemoPrefix = $exercises->findOneByTopicAndSlug($lf5Topic, 'demo-custom-exercise');
        self::assertInstanceOf(Exercise::class, $customDemoPrefix);
        self::assertSame('Custom demo-prefixed question?', $customDemoPrefix->getQuestionMarkdown());
    }

    public function testReseedingAfterPublishingSlugChangeReplacesDemoExercise(): void
    {
        $firstTester = new CommandTester($this->service(SeedDemoDataCommand::class));
        self::assertSame(Command::SUCCESS, $firstTester->execute([]));

        $entityManager = $this->service(EntityManagerInterface::class);
        $exercises = $this->service(ExerciseRepository::class);
        $revisions = $this->service(ExerciseRevisionRepository::class);
        $topic = $this->service(TopicRepository::class)->findOneBySlug('lf-05');
        self::assertInstanceOf(Topic::class, $topic);
        $admin = $this->service(UserRepository::class)->findOneByEmail('admin@learningside.local');
        self::assertInstanceOf(User::class, $admin);
        $slugChange = $exercises->findOneByTopicAndSlug($topic, 'demo-slug-change');
        self::assertInstanceOf(Exercise::class, $slugChange);
        $pending = $revisions->findPendingForExercise($slugChange);
        self::assertNotNull($pending);

        $workflow = $this->service(ContentWorkflow::class);
        $workflow->publishExerciseRevision($slugChange, $pending, $admin);
        $entityManager->flush();
        $entityManager->clear();

        self::assertInstanceOf(Exercise::class, $exercises->findOneBy(['slug' => 'demo-slug-change-v2']));

        $secondTester = new CommandTester($this->service(SeedDemoDataCommand::class));
        self::assertSame(Command::SUCCESS, $secondTester->execute([]));

        $entityManager->clear();
        self::assertNull($exercises->findOneBy(['slug' => 'demo-slug-change-v2']));
        $lf5Topic = $this->service(TopicRepository::class)->findOneBySlug('lf-05');
        self::assertInstanceOf(Topic::class, $lf5Topic);
        self::assertCount(\count(DemoExerciseSeeder::SCENARIO_SLUGS), $exercises->findBy(['topic' => $lf5Topic, 'slug' => DemoExerciseSeeder::SCENARIO_SLUGS]));

        $fresh = $exercises->findOneByTopicAndSlug($lf5Topic, 'demo-slug-change');
        self::assertInstanceOf(Exercise::class, $fresh);
        self::assertSame('demo-slug-change', $fresh->getSlug());
        $freshPending = $revisions->findPendingForExercise($fresh);
        self::assertNotNull($freshPending);
        self::assertSame('demo-slug-change-v2', $freshPending->getSlug());
    }
}
