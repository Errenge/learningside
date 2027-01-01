<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\MemberProgress;
use App\Entity\User;
use App\Repository\AttemptRepository;
use App\Repository\ExerciseRepository;

/**
 * Aggregates learning progress for group members. Only published exercises in
 * published lessons of active professions count towards the pool (same rules
 * as the individual progress page).
 */
final class GroupProgressService
{
    public function __construct(
        private readonly ExerciseRepository $exercises,
        private readonly AttemptRepository $attempts,
    ) {
    }

    /**
     * @param list<User> $members
     *
     * @return list<MemberProgress>
     */
    public function forMembers(array $members): array
    {
        if ([] === $members) {
            return [];
        }

        $published = $this->exercises->findPublishedWithPublishedLesson();
        $poolIds = [];

        foreach ($published as $exercise) {
            $poolIds[$exercise->getId()->toRfc4122()] = true;
        }

        $totalPool = \count($poolIds);
        $result = [];

        foreach ($members as $member) {
            $attemptCount = 0;
            $attempted = [];
            $passed = [];
            $lastAttempt = null;

            foreach ($this->attempts->findByUser($member) as $attempt) {
                if (!$attempt->matchesExerciseType()) {
                    continue;
                }

                $exerciseId = $attempt->getExercise()->getId()->toRfc4122();

                if (!isset($poolIds[$exerciseId])) {
                    continue;
                }

                ++$attemptCount;
                $attempted[$exerciseId] = true;

                if ($attempt->isPassed()) {
                    $passed[$exerciseId] = true;
                }

                if (null === $lastAttempt || $attempt->getCreatedAt() > $lastAttempt) {
                    $lastAttempt = $attempt->getCreatedAt();
                }
            }

            $lastLogin = $member->getLastLoginAt();
            $lastActivity = $lastAttempt;

            if (null !== $lastLogin && (null === $lastActivity || $lastLogin > $lastActivity)) {
                $lastActivity = $lastLogin;
            }

            $result[] = new MemberProgress(
                $member,
                $attemptCount,
                \count($attempted),
                \count($passed),
                max(0, $totalPool - \count($passed)),
                $lastActivity,
            );
        }

        return $result;
    }
}
