<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Invite;
use App\Entity\LearningGroup;
use App\Entity\User;
use App\Enum\InviteStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Invite>
 */
final class InviteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Invite::class);
    }

    public function findOneById(string $id): ?Invite
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $this->find($uuid);
    }

    public function findOneByTokenHash(string $tokenHash): ?Invite
    {
        return $this->findOneBy(['tokenHash' => $tokenHash]);
    }

    public function findPendingByEmail(string $email): ?Invite
    {
        /** @var Invite|null $invite */
        $invite = $this->createQueryBuilder('i')
            ->andWhere('i.email = :email')
            ->andWhere('i.status = :pending')
            ->andWhere('i.expiresAt > :now')
            ->setParameter('email', mb_strtolower(trim($email)))
            ->setParameter('pending', InviteStatus::Pending->value)
            ->setParameter('now', new \DateTimeImmutable(), Types::DATETIME_IMMUTABLE)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $invite;
    }

    /**
     * Pending invitations whose expiry date has passed.
     *
     * @return list<Invite>
     */
    public function findExpiredPending(\DateTimeImmutable $now): array
    {
        /** @var list<Invite> $result */
        $result = $this->createQueryBuilder('i')
            ->andWhere('i.status = :pending')
            ->andWhere('i.expiresAt <= :now')
            ->setParameter('pending', InviteStatus::Pending->value)
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * @return list<Invite>
     */
    public function findPendingForManager(User $manager): array
    {
        $builder = $this->createQueryBuilder('i')
            ->andWhere('i.status = :pending')
            ->andWhere('i.expiresAt > :now')
            ->setParameter('pending', InviteStatus::Pending->value)
            ->setParameter('now', new \DateTimeImmutable(), Types::DATETIME_IMMUTABLE)
            ->orderBy('i.createdAt', 'DESC');

        if (!\in_array(User::ROLE_ADMIN, $manager->getRoles(), true)) {
            $builder->andWhere('i.invitedBy = :manager')
                ->setParameter('manager', $manager->getId(), 'uuid');
        }

        /** @var list<Invite> $result */
        $result = $builder->getQuery()->getResult();

        return $result;
    }

    /**
     * @return list<Invite>
     */
    public function findPendingByGroup(LearningGroup $group): array
    {
        /** @var list<Invite> $result */
        $result = $this->createQueryBuilder('i')
            ->andWhere('i.learningGroup = :group')
            ->andWhere('i.status = :pending')
            ->andWhere('i.expiresAt > :now')
            ->setParameter('group', $group->getId(), 'uuid')
            ->setParameter('pending', InviteStatus::Pending->value)
            ->setParameter('now', new \DateTimeImmutable(), Types::DATETIME_IMMUTABLE)
            ->orderBy('i.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        return $result;
    }
}
