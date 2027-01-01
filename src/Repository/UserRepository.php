<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\LearningGroup;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Security\User\UserLoaderInterface;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<User>
 */
final class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface, UserLoaderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public function loadUserByIdentifier(string $identifier): ?User
    {
        $normalized = mb_strtolower(trim($identifier));

        if ('' === $normalized) {
            return null;
        }

        return $this->findOneBy(['email' => $normalized]) ?? $this->findOneBy(['username' => $normalized]);
    }

    public function findOneByEmail(string $email): ?User
    {
        return $this->findOneBy(['email' => mb_strtolower(trim($email))]);
    }

    public function findOneByUsername(string $username): ?User
    {
        return $this->findOneBy(['username' => mb_strtolower(trim($username))]);
    }

    public function findOneById(string $id): ?User
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $this->find($uuid);
    }

    /**
     * All members of a group (managed accounts and accepted e-mail invitations).
     *
     * @return list<User>
     */
    public function findMembersByGroup(LearningGroup $group): array
    {
        /** @var list<User> $result */
        $result = $this->findBy(['learningGroup' => $group], ['displayName' => 'ASC']);

        return $result;
    }

    /**
     * Managed accounts without a group: own accounts, or all managed accounts for admins.
     *
     * @return list<User>
     */
    public function findManagedWithoutGroup(User $manager): array
    {
        $builder = $this->createQueryBuilder('u')
            ->andWhere('u.learningGroup IS NULL')
            ->andWhere('u.managedBy IS NOT NULL')
            ->orderBy('u.displayName', 'ASC');

        if (!\in_array(User::ROLE_ADMIN, $manager->getRoles(), true)) {
            $builder->andWhere('u.managedBy = :manager')->setParameter('manager', $manager->getId(), 'uuid');
        }

        /** @var list<User> $result */
        $result = $builder->getQuery()->getResult();

        return $result;
    }

    /**
     * Active staff accounts that can be assigned to uploads.
     *
     * @return list<User>
     */
    public function findActiveStaff(): array
    {
        $builder = $this->createQueryBuilder('u')
            ->andWhere('u.active = true')
            ->andWhere('(u.roles LIKE :admin OR u.roles LIKE :moderator OR u.roles LIKE :groupManager)')
            ->setParameter('admin', '%"ROLE_ADMIN"%')
            ->setParameter('moderator', '%"ROLE_MODERATOR"%')
            ->setParameter('groupManager', '%"ROLE_GROUP_MANAGER"%')
            ->orderBy('u.displayName', 'ASC');

        /** @var list<User> $result */
        $result = $builder->getQuery()->getResult();

        return $result;
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(\sprintf('Unsupported user class "%s".', $user::class));
        }

        $user->setPasswordHash($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }
}
