<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Exercise;
use App\Entity\ExerciseRevision;
use App\Enum\ContentStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ExerciseRevision>
 */
final class ExerciseRevisionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ExerciseRevision::class);
    }

    /**
     * @return list<ExerciseRevision>
     */
    public function findHistory(Exercise $exercise): array
    {
        return $this->findBy(['exercise' => $exercise], ['versionNumber' => 'DESC']);
    }

    public function findLatestForExercise(Exercise $exercise): ?ExerciseRevision
    {
        return $this->findOneBy(['exercise' => $exercise], ['versionNumber' => 'DESC']);
    }

    public function findLatestPublishedForExercise(Exercise $exercise): ?ExerciseRevision
    {
        return $this->findOneBy(
            ['exercise' => $exercise, 'status' => ContentStatus::Published->value],
            ['versionNumber' => 'DESC'],
        );
    }

    public function findPendingForExercise(Exercise $exercise): ?ExerciseRevision
    {
        $submitted = $this->findOneBy(
            ['exercise' => $exercise, 'status' => ContentStatus::Submitted->value],
            ['versionNumber' => 'DESC'],
        );
        $inReview = $this->findOneBy(
            ['exercise' => $exercise, 'status' => ContentStatus::InReview->value],
            ['versionNumber' => 'DESC'],
        );

        if (null === $submitted) {
            return $inReview;
        }

        if (null === $inReview) {
            return $submitted;
        }

        return $submitted->getVersionNumber() >= $inReview->getVersionNumber() ? $submitted : $inReview;
    }

    public function findOneByExerciseAndVersion(Exercise $exercise, int $versionNumber): ?ExerciseRevision
    {
        return $this->findOneBy(['exercise' => $exercise, 'versionNumber' => $versionNumber]);
    }
}
