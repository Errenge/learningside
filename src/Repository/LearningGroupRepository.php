<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\LearningGroup;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<LearningGroup>
 */
final class LearningGroupRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LearningGroup::class);
    }

    /**
     * Groups visible to a manager: own groups, or all groups for admins.
     *
     * @return list<LearningGroup>
     */
    public function findForManager(User $manager): array
    {
        if (\in_array(User::ROLE_ADMIN, $manager->getRoles(), true)) {
            return $this->findBy([], ['name' => 'ASC']);
        }

        return $this->findBy(['manager' => $manager], ['name' => 'ASC']);
    }

    /**
     * Groups the user owns (used for account creation choices).
     *
     * @return list<LearningGroup>
     */
    public function findOwnedBy(User $manager, bool $onlyActive = false): array
    {
        $criteria = ['manager' => $manager];

        if ($onlyActive) {
            $criteria['archivedAt'] = null;
        }

        return $this->findBy($criteria, ['name' => 'ASC']);
    }

    public function findOneById(string $id): ?LearningGroup
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $this->find($uuid);
    }
}
