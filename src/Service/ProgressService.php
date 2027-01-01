<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\ExerciseProgress;
use App\Dto\TopicProgress;
use App\Entity\Attempt;
use App\Entity\Exercise;
use App\Entity\Lesson;
use App\Entity\User;
use App\Repository\AttemptRepository;
use App\Repository\ExerciseRepository;

/**
 * Aggregates a user's attempts per exercise/topic (see docs/06, increment 1d).
 * Only the user's own attempts are considered, and only published exercises
 * in published lessons are included.
 */
final class ProgressService
{
    public function __construct(
        private readonly ExerciseRepository $exercises,
        private readonly AttemptRepository $attempts,
    ) {
    }

    /**
     * @return list<ExerciseProgress>
     */
    public function forLesson(User $user, Lesson $lesson): array
    {
        $exercises = $this->exercises->findPublishedByLesson($lesson);

        return $this->build($exercises, $this->attemptsByExercise($user));
    }

    /**
     * @return list<TopicProgress>
     */
    public function overview(User $user): array
    {
        $exercises = $this->exercises->findPublishedWithPublishedLesson();
        $items = $this->build($exercises, $this->attemptsByExercise($user));
        /** @var array<string, array{topic: \App\Entity\Topic, items: list<ExerciseProgress>}> $grouped */
        $grouped = [];

        foreach ($items as $item) {
            $topic = $item->exercise->getTopic();
            $key = $topic->getId()->toRfc4122();
            $grouped[$key] ??= ['topic' => $topic, 'items' => []];
            $grouped[$key]['items'][] = $item;
        }

        $result = [];

        foreach ($grouped as $group) {
            $result[] = new TopicProgress($group['topic'], $group['items']);
        }

        return $result;
    }

    /**
     * @return array<string, list<Attempt>>
     */
    private function attemptsByExercise(User $user): array
    {
        /** @var array<string, list<Attempt>> $byExercise */
        $byExercise = [];

        foreach ($this->attempts->findByUser($user) as $attempt) {
            if (!$attempt->matchesExerciseType()) {
                continue;
            }

            $byExercise[$attempt->getExercise()->getId()->toRfc4122()][] = $attempt;
        }

        return $byExercise;
    }

    /**
     * @param list<Exercise>               $exercises
     * @param array<string, list<Attempt>> $attemptsByExercise
     *
     * @return list<ExerciseProgress>
     */
    private function build(array $exercises, array $attemptsByExercise): array
    {
        $result = [];

        foreach ($exercises as $exercise) {
            $attempts = $attemptsByExercise[$exercise->getId()->toRfc4122()] ?? [];
            $bestScore = 0;
            $passed = false;

            foreach ($attempts as $attempt) {
                $bestScore = max($bestScore, $attempt->getScore());
                $passed = $passed || $attempt->isPassed();
            }

            $result[] = new ExerciseProgress($exercise, \count($attempts), $bestScore, $passed);
        }

        return $result;
    }
}
