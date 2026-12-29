<?php

declare(strict_types=1);

namespace App\Dev;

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
use App\Repository\LessonRepository;
use App\Repository\ProfessionRepository;
use App\Repository\TopicRepository;
use App\Repository\UserRepository;
use App\Service\ContentWorkflow;
use App\Service\ExerciseRevisionService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Seeds one demo exercise for every exercise workflow and history scenario.
 *
 * Only for dev/test environments (enforced by the calling commands). Running
 * it again resets only the demo scenario exercises (slugs starting with
 * "demo-") and leaves all other exercises untouched.
 */
final class DemoExerciseSeeder
{
    /**
     * @var list<string>
     */
    public const array SCENARIO_SLUGS = [
        'demo-draft',
        'demo-draft-no-lesson',
        'demo-submitted',
        'demo-rejected',
        'demo-published',
        'demo-pending-change',
        'demo-rejected-change',
        'demo-versions',
        'demo-revert-pending',
        'demo-promoted',
        'demo-promoted-copy',
        'demo-slug-change',
    ];

    /**
     * Slugs a demo exercise can have after changes are published (e.g. the
     * pending slug change of "demo-slug-change"). Cleaned up as well so
     * reseeding never collides with a published demo slug.
     *
     * @var list<string>
     */
    private const array CLEANUP_SLUGS = [
        'demo-slug-change-v2',
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProfessionRepository $professions,
        private readonly TopicRepository $topics,
        private readonly LessonRepository $lessons,
        private readonly ExerciseRepository $exercises,
        private readonly ExerciseRevisionRepository $revisions,
        private readonly UserRepository $users,
        private readonly ExerciseRevisionService $revisionService,
        private readonly ContentWorkflow $workflow,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {
    }

    /**
     * @return list<array{slug: string, status: string, scenario: string}>
     */
    public function seed(): array
    {
        if (!DemoAccounts::isAllowedEnvironment($this->environment)) {
            throw new \RuntimeException(\sprintf('Demo exercises must not be seeded in the "%s" environment.', $this->environment));
        }

        $this->entityManager->clear();
        $admin = $this->users->findOneByEmail(DemoAccounts::ACCOUNTS[0]['email']);

        if (!$admin instanceof User) {
            throw new \RuntimeException('The demo admin account is required to seed demo exercises.');
        }

        [$topic, $lesson] = $this->ensureBaseContent($admin);
        $this->deleteExisting($topic);

        $rows = [];

        $draft = $this->createExercise(
            $topic,
            $lesson,
            $admin,
            'demo-draft',
            'Demo: Entwurf – diese Übung wurde noch nicht eingereicht.',
            'Demo-Erklärung für den Entwurf.',
            ContentStatus::Draft,
        );
        $this->entityManager->flush();
        $rows[] = ['slug' => 'demo-draft', 'status' => $draft->getStatus()->value, 'scenario' => 'Draft (initial revision)'];

        $draftNoLesson = $this->createExercise(
            $topic,
            null,
            $admin,
            'demo-draft-no-lesson',
            'Demo: Entwurf ohne Lektion.',
            'Demo-Erklärung für einen Entwurf ohne Lektion.',
            ContentStatus::Draft,
        );
        $this->entityManager->flush();
        $rows[] = ['slug' => 'demo-draft-no-lesson', 'status' => $draftNoLesson->getStatus()->value, 'scenario' => 'Draft without lesson'];

        $submitted = $this->createExercise(
            $topic,
            $lesson,
            $admin,
            'demo-submitted',
            'Demo: Eingereicht – wartet auf Review.',
            'Demo-Erklärung für eine eingereichte Übung.',
            ContentStatus::Submitted,
            ExerciseType::McMultiple,
            Difficulty::Medium,
            $this->multipleOptions(),
        );
        $this->entityManager->flush();
        $rows[] = ['slug' => 'demo-submitted', 'status' => $submitted->getStatus()->value, 'scenario' => 'Submitted (waiting for review)'];

        $rejected = $this->createExercise(
            $topic,
            $lesson,
            $admin,
            'demo-rejected',
            'Demo: Abgelehnte Übung mit Begründung.',
            'Demo-Erklärung für eine abgelehnte Übung.',
            ContentStatus::Submitted,
        );
        $this->entityManager->flush();
        $this->workflow->rejectExercise($rejected, $admin, 'Demo: Begründung – die Aufgabe ist noch unvollständig.');
        $this->revisionService->syncCurrentRevision($rejected);
        $this->entityManager->flush();
        $rows[] = ['slug' => 'demo-rejected', 'status' => $rejected->getStatus()->value, 'scenario' => 'Rejected (with review note)'];

        $published = $this->createSubmitted($topic, $lesson, $admin, 'demo-published', 'Demo: Veröffentlichte Übung ohne ausstehende Änderung.', 'Demo-Erklärung für die veröffentlichte Übung.');
        $this->publishNew($published, $admin);
        $rows[] = ['slug' => 'demo-published', 'status' => $published->getStatus()->value, 'scenario' => 'Published (current version only)'];

        $pendingChange = $this->createSubmitted($topic, $lesson, $admin, 'demo-pending-change', 'Demo: Live-Fassung mit ausstehender Änderung.', 'Demo-Erklärung der Live-Fassung.');
        $this->publishNew($pendingChange, $admin);
        $this->stageChange(
            $pendingChange,
            'demo-pending-change',
            'Demo: Ausstehende Änderung (wartet auf Review).',
            'Demo-Erklärung der ausstehenden Änderung.',
            'Neue richtige Antwort (Revision)',
            'Neue falsche Antwort (Revision)',
        );
        $rows[] = ['slug' => 'demo-pending-change', 'status' => $pendingChange->getStatus()->value, 'scenario' => 'Published with pending change'];

        $rejectedChange = $this->createSubmitted($topic, $lesson, $admin, 'demo-rejected-change', 'Demo: Live-Fassung mit abgelehnter Änderung in der History.', 'Demo-Erklärung der Live-Fassung.');
        $this->publishNew($rejectedChange, $admin);
        $rejectedRevision = $this->stageChange(
            $rejectedChange,
            'demo-rejected-change',
            'Demo: Abgelehnte Änderung (Revision 2).',
            'Demo-Erklärung der abgelehnten Änderung.',
            'Abgelehnte richtige Antwort (Revision)',
            'Abgelehnte falsche Antwort (Revision)',
        );
        $this->workflow->rejectExerciseRevision($rejectedChange, $rejectedRevision, $admin, 'Demo: Begründung – die Änderung war unklar.');
        $this->entityManager->flush();
        $rows[] = ['slug' => 'demo-rejected-change', 'status' => $rejectedChange->getStatus()->value, 'scenario' => 'Published with rejected change in history'];

        $versions = $this->createSubmitted($topic, $lesson, $admin, 'demo-versions', 'Demo: Version 1 (ältere veröffentlichte Fassung).', 'Demo-Erklärung für Version 1.');
        $this->publishNew($versions, $admin);
        $versionTwo = $this->stageChange(
            $versions,
            'demo-versions',
            'Demo: Version 2 (aktuell veröffentlicht).',
            'Demo-Erklärung für Version 2.',
            'Richtige Antwort aus Version 2',
            'Falsche Antwort aus Version 2',
        );
        $this->workflow->publishExerciseRevision($versions, $versionTwo, $admin);
        $this->entityManager->flush();
        $rows[] = ['slug' => 'demo-versions', 'status' => $versions->getStatus()->value, 'scenario' => 'Two published versions (revert available)'];

        $revertPending = $this->createSubmitted($topic, $lesson, $admin, 'demo-revert-pending', 'Demo: Version 1 (vor dem Revert).', 'Demo-Erklärung für Version 1 vor dem Revert.');
        $this->publishNew($revertPending, $admin);
        $revertVersionTwo = $this->stageChange(
            $revertPending,
            'demo-revert-pending',
            'Demo: Version 2 (Live-Fassung vor Revert).',
            'Demo-Erklärung für Version 2 vor dem Revert.',
            'Richtige Antwort aus Version 2',
            'Falsche Antwort aus Version 2',
        );
        $this->workflow->publishExerciseRevision($revertPending, $revertVersionTwo, $admin);
        $this->entityManager->flush();
        $versionOne = $this->revisions->findOneByExerciseAndVersion($revertPending, 1);

        if (!$versionOne instanceof ExerciseRevision) {
            throw new \RuntimeException('Expected version 1 of demo-revert-pending to exist.');
        }

        $this->revisionService->stageRevert($revertPending, $versionOne);
        $this->entityManager->flush();
        $rows[] = ['slug' => 'demo-revert-pending', 'status' => $revertPending->getStatus()->value, 'scenario' => 'Published with pending revert of version 1'];

        $promoted = $this->createSubmitted($topic, $lesson, $admin, 'demo-promoted', 'Demo: Live-Fassung, deren Änderung in eine neue Übung übernommen wurde.', 'Demo-Erklärung der Live-Fassung.');
        $this->publishNew($promoted, $admin);
        $promotedRevision = $this->stageChange(
            $promoted,
            'demo-promoted',
            'Demo: Änderung für eine neue Übung.',
            'Demo-Erklärung der übernommenen Änderung.',
            'Richtige Antwort der neuen Übung',
            'Falsche Antwort der neuen Übung',
        );
        $copy = $this->revisionService->createNewExerciseFromRevision($promotedRevision, 'demo-promoted-copy', $admin);
        $this->entityManager->flush();
        $rows[] = ['slug' => 'demo-promoted', 'status' => $promoted->getStatus()->value, 'scenario' => 'Published with archived revision (promoted)'];
        $rows[] = ['slug' => 'demo-promoted-copy', 'status' => $copy->getStatus()->value, 'scenario' => 'Submitted exercise created via promote'];

        $slugChange = $this->createSubmitted($topic, $lesson, $admin, 'demo-slug-change', 'Demo: Live-Fassung mit ausstehender Slug-Änderung.', 'Demo-Erklärung der Live-Fassung.');
        $this->publishNew($slugChange, $admin);
        $this->stageChange(
            $slugChange,
            'demo-slug-change-v2',
            'Demo: Ausstehende Slug-Änderung (neuer Slug nach Freigabe).',
            'Demo-Erklärung der ausstehenden Slug-Änderung.',
            'Richtige Antwort mit neuem Slug',
            'Falsche Antwort mit neuem Slug',
        );
        $rows[] = ['slug' => 'demo-slug-change', 'status' => $slugChange->getStatus()->value, 'scenario' => 'Published with pending slug change'];

        return $rows;
    }

    /**
     * @return array{Topic, Lesson}
     */
    private function ensureBaseContent(User $admin): array
    {
        $profession = $this->professions->findOneBySlug('fachinformatiker-ae');

        if (!$profession instanceof Profession) {
            $profession = new Profession('fachinformatiker-ae', 'Fachinformatiker/-in für Anwendungsentwicklung');
            $this->entityManager->persist($profession);
        }

        $topic = $this->topics->findOneByProfessionAndSlug($profession, 'lf-05');

        if (!$topic instanceof Topic) {
            $topic = new Topic($profession, TopicArea::School, 'lf-05', 'LF5 – Software zur Verwaltung von Daten anpassen');
            $topic->setLfNumber(5);
            $topic->setSortOrder(50);
            $this->entityManager->persist($topic);
        }

        $lesson = $this->lessons->findOneByTopicAndSlug($topic, 'sql-grundlagen');

        if (!$lesson instanceof Lesson) {
            $lesson = new Lesson(
                $topic,
                'sql-grundlagen',
                'Datenbanken und SQL-Grundlagen (Demo)',
                'Demo lesson for local exercise scenarios (dev/test only).',
                ContentStatus::Published,
                ContentSource::Human,
            );
            $lesson->setCreatedBy($admin);
            $this->entityManager->persist($lesson);
        }

        return [$topic, $lesson];
    }

    private function deleteExisting(Topic $topic): void
    {
        foreach (array_unique([...self::SCENARIO_SLUGS, ...self::CLEANUP_SLUGS]) as $slug) {
            $existing = $this->exercises->findOneByTopicAndSlug($topic, $slug);

            if ($existing instanceof Exercise) {
                $this->entityManager->remove($existing);
            }
        }

        $this->entityManager->flush();
    }

    private function createSubmitted(
        Topic $topic,
        ?Lesson $lesson,
        User $admin,
        string $slug,
        string $question,
        string $explanation,
    ): Exercise {
        return $this->createExercise($topic, $lesson, $admin, $slug, $question, $explanation, ContentStatus::Submitted);
    }

    /**
     * @param list<array{text: string, isCorrect: bool}>|null $options
     */
    private function createExercise(
        Topic $topic,
        ?Lesson $lesson,
        User $admin,
        string $slug,
        string $question,
        string $explanation,
        ContentStatus $status,
        ExerciseType $type = ExerciseType::McSingle,
        Difficulty $difficulty = Difficulty::Easy,
        ?array $options = null,
    ): Exercise {
        $exercise = new Exercise($topic, $slug, $type, $difficulty, $question, $explanation, $status, ContentSource::Human, $lesson);
        $exercise->syncOptions($options ?? $this->singleOptions('Richtige Antwort (Demo)', 'Falsche Antwort (Demo)'));
        $exercise->setCreatedBy($admin);
        $this->entityManager->persist($exercise);
        $this->revisionService->recordInitialRevision($exercise);

        return $exercise;
    }

    private function publishNew(Exercise $exercise, User $admin): void
    {
        $this->workflow->publishExercise($exercise, $admin);
        $this->revisionService->syncCurrentRevision($exercise);
        $this->entityManager->flush();
    }

    private function stageChange(
        Exercise $exercise,
        string $slug,
        string $question,
        string $explanation,
        string $correctOption,
        string $wrongOption,
    ): ExerciseRevision {
        $revision = $this->revisionService->stagePublishedChange(
            $exercise,
            $slug,
            ExerciseType::McSingle,
            Difficulty::Medium,
            $question,
            $explanation,
            $this->singleOptions($correctOption, $wrongOption),
            ContentSource::Human,
        );

        if (!$revision instanceof ExerciseRevision) {
            throw new \RuntimeException(\sprintf('Could not stage change for demo exercise "%s".', $exercise->getSlug()));
        }

        $this->entityManager->flush();

        return $revision;
    }

    /**
     * @return list<array{text: string, isCorrect: bool}>
     */
    private function singleOptions(string $correct, string $wrong): array
    {
        return [
            ['text' => $correct, 'isCorrect' => true],
            ['text' => $wrong, 'isCorrect' => false],
        ];
    }

    /**
     * @return list<array{text: string, isCorrect: bool}>
     */
    private function multipleOptions(): array
    {
        return [
            ['text' => 'Antwort A (Demo)', 'isCorrect' => true],
            ['text' => 'Antwort B (Demo)', 'isCorrect' => true],
            ['text' => 'Antwort C (Demo)', 'isCorrect' => false],
        ];
    }
}
