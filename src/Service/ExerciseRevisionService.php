<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Exercise;
use App\Entity\ExerciseOption;
use App\Entity\ExerciseRevision;
use App\Entity\User;
use App\Enum\ContentSource;
use App\Enum\ContentStatus;
use App\Enum\Difficulty;
use App\Enum\ExerciseType;
use App\Repository\ExerciseRepository;
use App\Repository\ExerciseRevisionRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Stages changes to published exercises as pending revisions and keeps the
 * complete version history without touching the live exercise until approval.
 */
final class ExerciseRevisionService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ExerciseRevisionRepository $revisions,
        private readonly ExerciseRepository $exercises,
    ) {
    }

    public function findPendingRevision(Exercise $exercise): ?ExerciseRevision
    {
        return $this->findPendingRevisionForExercise($exercise);
    }

    public function recordInitialRevision(Exercise $exercise): ExerciseRevision
    {
        $existing = $this->findLatestRevisionForExercise($exercise);

        if (null !== $existing) {
            return $existing;
        }

        $revision = $this->createRevisionFromExercise($exercise, 1, $exercise->getStatus());
        $this->entityManager->persist($revision);

        return $revision;
    }

    public function ensurePublishedRevision(Exercise $exercise): ExerciseRevision
    {
        $published = $this->findLatestPublishedRevisionForExercise($exercise);

        if (null !== $published) {
            return $published;
        }

        $latest = $this->findLatestRevisionForExercise($exercise);
        $version = null !== $latest ? $latest->getVersionNumber() + 1 : 1;
        $revision = $this->createRevisionFromExercise(
            $exercise,
            $version,
            ContentStatus::Published,
            $exercise->getReviewedBy(),
            $exercise->getReviewedAt(),
            null,
        );
        $this->entityManager->persist($revision);

        return $revision;
    }

    public function syncCurrentRevision(Exercise $exercise): void
    {
        $latest = $this->findLatestRevisionForExercise($exercise);
        $options = $this->optionsSnapshotFromExercise($exercise);

        if (null === $latest) {
            $revision = $this->createRevisionFromExercise(
                $exercise,
                1,
                $exercise->getStatus(),
                $exercise->getReviewedBy(),
                $exercise->getReviewedAt(),
                $exercise->getReviewNote(),
            );
            $this->entityManager->persist($revision);

            return;
        }

        if (ContentStatus::Published === $latest->getStatus()) {
            $revision = new ExerciseRevision(
                $exercise,
                $latest->getVersionNumber() + 1,
                $exercise->getSlug(),
                $exercise->getType(),
                $exercise->getDifficulty(),
                $exercise->getQuestionMarkdown(),
                $exercise->getExplanationMarkdown(),
                $options,
                $exercise->getSource(),
                $exercise->getStatus(),
                $exercise->getReviewedBy(),
                $exercise->getReviewedAt(),
                $exercise->getReviewNote(),
                sampleSolutionMarkdown: $exercise->getSampleSolutionMarkdown(),
            );
            $this->entityManager->persist($revision);

            return;
        }

        $latest->updateSnapshot(
            $exercise->getSlug(),
            $exercise->getType(),
            $exercise->getDifficulty(),
            $exercise->getQuestionMarkdown(),
            $exercise->getExplanationMarkdown(),
            $options,
            $exercise->getSource(),
            $exercise->getSampleSolutionMarkdown(),
        );
        $latest->setStatus($exercise->getStatus());
        $latest->setReviewedBy($exercise->getReviewedBy());
        $latest->setReviewedAt($exercise->getReviewedAt());
        $latest->setReviewNote($exercise->getReviewNote());
    }

    /**
     * Stages a changed exercise as a pending revision while the published
     * exercise row stays untouched. Returns null when the proposed content
     * matches the live content (or cancels an existing pending revision that
     * was reverted to the live content).
     *
     * @param list<array{text: string, isCorrect: bool}> $options
     */
    public function stagePublishedChange(
        Exercise $exercise,
        string $slug,
        ExerciseType $type,
        Difficulty $difficulty,
        string $questionMarkdown,
        string $explanationMarkdown,
        array $options,
        ContentSource $source,
        ?string $sampleSolutionMarkdown = null,
    ): ?ExerciseRevision {
        $this->assertSlugAvailableForExercise($exercise, $slug);

        $proposedOptions = $this->normalizeOptions($options);
        $proposedSampleSolution = $this->normalizeSampleSolution($sampleSolutionMarkdown);
        $live = $this->snapshotFromExercise($exercise);
        $pending = $this->findPendingRevisionForExercise($exercise);

        if (null !== $pending) {
            if ($this->matchesSnapshots($live, $slug, $type, $difficulty, $questionMarkdown, $explanationMarkdown, $proposedOptions, $source, $proposedSampleSolution)) {
                $this->entityManager->remove($pending);

                return null;
            }

            if (!$this->matchesRevision($pending, $slug, $type, $difficulty, $questionMarkdown, $explanationMarkdown, $proposedOptions, $source, $proposedSampleSolution)) {
                $pending->updateSnapshot(
                    $slug,
                    $type,
                    $difficulty,
                    $questionMarkdown,
                    $explanationMarkdown,
                    $proposedOptions,
                    $source,
                    $proposedSampleSolution,
                );

                return $pending;
            }

            return null;
        }

        if ($this->matchesSnapshots($live, $slug, $type, $difficulty, $questionMarkdown, $explanationMarkdown, $proposedOptions, $source, $proposedSampleSolution)) {
            return null;
        }

        if (null === $this->findLatestPublishedRevisionForExercise($exercise)) {
            $this->ensurePublishedRevision($exercise);
        }

        $latest = $this->findLatestRevisionForExercise($exercise);
        $version = ($latest?->getVersionNumber() ?? 0) + 1;
        $revision = new ExerciseRevision(
            $exercise,
            $version,
            $slug,
            $type,
            $difficulty,
            $questionMarkdown,
            $explanationMarkdown,
            $proposedOptions,
            $source,
            ContentStatus::Submitted,
            sampleSolutionMarkdown: $proposedSampleSolution,
        );
        $this->entityManager->persist($revision);

        return $revision;
    }

    public function assertRevisionSlugAvailable(ExerciseRevision $revision): void
    {
        $this->assertSlugAvailableForExercise($revision->getExercise(), $revision->getSlug());
    }

    public function changePendingRevisionSlug(ExerciseRevision $revision, string $newSlug): void
    {
        if (!$this->isPending($revision)) {
            throw new \InvalidArgumentException('Only pending revisions can change their slug.');
        }

        $newSlug = trim($newSlug);
        $this->assertValidSlug($newSlug);
        $this->assertSlugAvailableForExercise($revision->getExercise(), $newSlug);
        $revision->setSlug($newSlug);
    }

    public function createNewExerciseFromRevision(ExerciseRevision $revision, string $newSlug, ?User $actor = null): Exercise
    {
        if (!$this->isPending($revision)) {
            throw new \InvalidArgumentException('Only pending revisions can be turned into a new exercise.');
        }

        $newSlug = trim($newSlug);
        $this->assertValidSlug($newSlug);

        $sourceExercise = $revision->getExercise();
        $topic = $sourceExercise->getTopic();
        $existing = $this->exercises->findOneByTopicAndSlug($topic, $newSlug);

        if (null !== $existing) {
            throw new \InvalidArgumentException(\sprintf('Exercise slug "%s" already exists in topic "%s".', $newSlug, $topic->getSlug()));
        }

        $newExercise = new Exercise(
            $topic,
            $newSlug,
            $revision->getType(),
            $revision->getDifficulty(),
            $revision->getQuestionMarkdown(),
            $revision->getExplanationMarkdown(),
            ContentStatus::Submitted,
            $revision->getSource(),
            $sourceExercise->getLesson(),
        );
        $newExercise->syncOptions($revision->getOptionsForSync());
        $newExercise->setSampleSolutionMarkdown($revision->getSampleSolutionMarkdown());
        $newExercise->setCreatedBy($actor);
        $newExercise->setSourceExercise($sourceExercise);
        $this->entityManager->persist($newExercise);
        $this->entityManager->persist($this->createRevisionFromExercise($newExercise, 1, ContentStatus::Submitted));

        $revision->setStatus(ContentStatus::Archived);
        $revision->setReviewedBy($actor);
        $revision->setReviewedAt(new \DateTimeImmutable());
        $revision->setReviewNote(\sprintf('Moved to new exercise "%s".', $newSlug));

        return $newExercise;
    }

    public function stageRevert(Exercise $exercise, ExerciseRevision $sourceRevision): ExerciseRevision
    {
        if (!$sourceRevision->getExercise()->getId()->equals($exercise->getId())) {
            throw new \InvalidArgumentException('Revision does not belong to exercise.');
        }

        if (ContentStatus::Published !== $sourceRevision->getStatus()) {
            throw new \InvalidArgumentException('Only published revisions can be restored.');
        }

        $sourceOptions = $this->normalizeOptions($sourceRevision->getOptionsForSync());
        $sourceSampleSolution = $sourceRevision->getSampleSolutionMarkdown();

        if ($this->matchesSnapshots(
            $this->snapshotFromExercise($exercise),
            $sourceRevision->getSlug(),
            $sourceRevision->getType(),
            $sourceRevision->getDifficulty(),
            $sourceRevision->getQuestionMarkdown(),
            $sourceRevision->getExplanationMarkdown(),
            $sourceOptions,
            $sourceRevision->getSource(),
            $sourceSampleSolution,
        )) {
            throw new \InvalidArgumentException(\sprintf('Revision %d already matches the current live content.', $sourceRevision->getVersionNumber()));
        }

        $existingPending = $this->findPendingRevisionForExercise($exercise);

        if (
            null !== $existingPending
            && $this->matchesRevision(
                $existingPending,
                $sourceRevision->getSlug(),
                $sourceRevision->getType(),
                $sourceRevision->getDifficulty(),
                $sourceRevision->getQuestionMarkdown(),
                $sourceRevision->getExplanationMarkdown(),
                $sourceOptions,
                $sourceRevision->getSource(),
                $sourceSampleSolution,
            )
        ) {
            return $existingPending;
        }

        $pending = $this->stagePublishedChange(
            $exercise,
            $sourceRevision->getSlug(),
            $sourceRevision->getType(),
            $sourceRevision->getDifficulty(),
            $sourceRevision->getQuestionMarkdown(),
            $sourceRevision->getExplanationMarkdown(),
            $sourceRevision->getOptionsForSync(),
            $sourceRevision->getSource(),
            $sourceSampleSolution,
        );

        if (null === $pending) {
            throw new \InvalidArgumentException(\sprintf('Revision %d already matches the current live content.', $sourceRevision->getVersionNumber()));
        }

        return $pending;
    }

    private function assertSlugAvailableForExercise(Exercise $exercise, string $slug): void
    {
        $existing = $this->exercises->findOneByTopicAndSlug($exercise->getTopic(), $slug);

        if (null !== $existing && !$existing->getId()->equals($exercise->getId())) {
            throw new \InvalidArgumentException(\sprintf('Exercise slug "%s" already exists in topic "%s".', $slug, $exercise->getTopic()->getSlug()));
        }
    }

    private function isPending(ExerciseRevision $revision): bool
    {
        return \in_array($revision->getStatus(), [ContentStatus::Submitted, ContentStatus::InReview], true);
    }

    private function findLatestRevisionForExercise(Exercise $exercise): ?ExerciseRevision
    {
        $latest = $this->revisions->findLatestForExercise($exercise);

        foreach ($this->entityManager->getUnitOfWork()->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof ExerciseRevision
                && $entity->getExercise()->getId()->equals($exercise->getId())
                && (null === $latest || $entity->getVersionNumber() > $latest->getVersionNumber())
            ) {
                $latest = $entity;
            }
        }

        return $latest;
    }

    private function findLatestPublishedRevisionForExercise(Exercise $exercise): ?ExerciseRevision
    {
        $latest = $this->revisions->findLatestPublishedForExercise($exercise);

        foreach ($this->entityManager->getUnitOfWork()->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof ExerciseRevision
                && $entity->getExercise()->getId()->equals($exercise->getId())
                && ContentStatus::Published === $entity->getStatus()
                && (null === $latest || $entity->getVersionNumber() > $latest->getVersionNumber())
            ) {
                $latest = $entity;
            }
        }

        return $latest;
    }

    private function findPendingRevisionForExercise(Exercise $exercise): ?ExerciseRevision
    {
        $pending = $this->revisions->findPendingForExercise($exercise);

        foreach ($this->entityManager->getUnitOfWork()->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof ExerciseRevision
                && $entity->getExercise()->getId()->equals($exercise->getId())
                && $this->isPending($entity)
                && (null === $pending || $entity->getVersionNumber() > $pending->getVersionNumber())
            ) {
                $pending = $entity;
            }
        }

        return $pending;
    }

    private function assertValidSlug(string $slug): void
    {
        if ('' === $slug || mb_strlen($slug) > 120 || 1 !== preg_match('/^[a-z0-9äöüß][a-z0-9äöüß-]*$/u', $slug)) {
            throw new \InvalidArgumentException('The exercise slug must match lowercase letters (a-z, ä, ö, ü, ß), digits and hyphens and not exceed 120 characters.');
        }
    }

    private function createRevisionFromExercise(
        Exercise $exercise,
        int $versionNumber,
        ContentStatus $status,
        ?User $reviewedBy = null,
        ?\DateTimeImmutable $reviewedAt = null,
        ?string $reviewNote = null,
    ): ExerciseRevision {
        return new ExerciseRevision(
            $exercise,
            $versionNumber,
            $exercise->getSlug(),
            $exercise->getType(),
            $exercise->getDifficulty(),
            $exercise->getQuestionMarkdown(),
            $exercise->getExplanationMarkdown(),
            $this->optionsSnapshotFromExercise($exercise),
            $exercise->getSource(),
            $status,
            $reviewedBy,
            $reviewedAt,
            $reviewNote,
            sampleSolutionMarkdown: $exercise->getSampleSolutionMarkdown(),
        );
    }

    /**
     * @return array{slug: string, type: ExerciseType, difficulty: Difficulty, questionMarkdown: string, explanationMarkdown: string, options: list<array{text: string, isCorrect: bool, sortOrder: int}>, source: ContentSource, sampleSolutionMarkdown: string|null}
     */
    private function snapshotFromExercise(Exercise $exercise): array
    {
        return [
            'slug' => $exercise->getSlug(),
            'type' => $exercise->getType(),
            'difficulty' => $exercise->getDifficulty(),
            'questionMarkdown' => $exercise->getQuestionMarkdown(),
            'explanationMarkdown' => $exercise->getExplanationMarkdown(),
            'options' => $this->optionsSnapshotFromExercise($exercise),
            'source' => $exercise->getSource(),
            'sampleSolutionMarkdown' => $this->normalizeSampleSolution($exercise->getSampleSolutionMarkdown()),
        ];
    }

    /**
     * @param array{slug: string, type: ExerciseType, difficulty: Difficulty, questionMarkdown: string, explanationMarkdown: string, options: list<array{text: string, isCorrect: bool, sortOrder: int}>, source: ContentSource, sampleSolutionMarkdown: string|null} $snapshot
     * @param list<array{text: string, isCorrect: bool, sortOrder: int}>                                                                                                                                                                                              $options
     */
    private function matchesSnapshots(
        array $snapshot,
        string $slug,
        ExerciseType $type,
        Difficulty $difficulty,
        string $questionMarkdown,
        string $explanationMarkdown,
        array $options,
        ContentSource $source,
        ?string $sampleSolutionMarkdown,
    ): bool {
        return $snapshot['slug'] === $slug
            && $snapshot['type'] === $type
            && $snapshot['difficulty'] === $difficulty
            && $snapshot['questionMarkdown'] === $questionMarkdown
            && $snapshot['explanationMarkdown'] === $explanationMarkdown
            && $snapshot['options'] === $options
            && $snapshot['source'] === $source
            && $snapshot['sampleSolutionMarkdown'] === $sampleSolutionMarkdown;
    }

    /**
     * @param list<array{text: string, isCorrect: bool, sortOrder: int}> $options
     */
    private function matchesRevision(
        ExerciseRevision $revision,
        string $slug,
        ExerciseType $type,
        Difficulty $difficulty,
        string $questionMarkdown,
        string $explanationMarkdown,
        array $options,
        ContentSource $source,
        ?string $sampleSolutionMarkdown,
    ): bool {
        return $revision->getSlug() === $slug
            && $revision->getType() === $type
            && $revision->getDifficulty() === $difficulty
            && $revision->getQuestionMarkdown() === $questionMarkdown
            && $revision->getExplanationMarkdown() === $explanationMarkdown
            && $revision->getOptions() === $options
            && $revision->getSource() === $source
            && $revision->getSampleSolutionMarkdown() === $sampleSolutionMarkdown;
    }

    private function normalizeSampleSolution(?string $sampleSolutionMarkdown): ?string
    {
        if (null === $sampleSolutionMarkdown) {
            return null;
        }

        $trimmed = trim($sampleSolutionMarkdown);

        return '' === $trimmed ? null : $trimmed;
    }

    /**
     * @return list<array{text: string, isCorrect: bool, sortOrder: int}>
     */
    private function optionsSnapshotFromExercise(Exercise $exercise): array
    {
        $options = array_values($exercise->getOptions()->toArray());
        usort(
            $options,
            static fn (ExerciseOption $left, ExerciseOption $right): int => $left->getSortOrder() <=> $right->getSortOrder(),
        );

        $snapshot = [];

        foreach ($options as $index => $option) {
            $snapshot[] = [
                'text' => $option->getText(),
                'isCorrect' => $option->isCorrect(),
                'sortOrder' => $index,
            ];
        }

        return $snapshot;
    }

    /**
     * @param list<array{text: string, isCorrect: bool}> $options
     *
     * @return list<array{text: string, isCorrect: bool, sortOrder: int}>
     */
    private function normalizeOptions(array $options): array
    {
        $normalized = [];

        foreach ($options as $index => $option) {
            $normalized[] = [
                'text' => $option['text'],
                'isCorrect' => $option['isCorrect'],
                'sortOrder' => $index,
            ];
        }

        return $normalized;
    }
}
