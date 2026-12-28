<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Attempt;
use App\Entity\Exercise;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Attempt>
 */
final class AttemptRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Attempt::class);
    }

    /**
     * @return list<Attempt>
     */
    public function findByUserAndExercise(User $user, Exercise $exercise): array
    {
        return $this->findBy(
            ['user' => $user, 'exercise' => $exercise],
            ['createdAt' => 'DESC'],
        );
    }

    /**
     * @return list<Attempt>
     */
    public function findByUser(User $user): array
    {
        return $this->findBy(['user' => $user], ['createdAt' => 'DESC']);
    }

    public function findOneByIdForUserAndExercise(string $id, User $user, Exercise $exercise): ?Attempt
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $this->findOneBy(['id' => $uuid, 'user' => $user, 'exercise' => $exercise]);
    }
}
