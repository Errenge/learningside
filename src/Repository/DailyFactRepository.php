<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\DailyFact;
use App\Entity\Profession;
use App\Enum\ContentStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<DailyFact>
 */
final class DailyFactRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DailyFact::class);
    }

    public function findOneByKey(string $key): ?DailyFact
    {
        return $this->findOneBy(['key' => $key]);
    }

    /**
     * Active, published facts that apply to the profession (own + global ones).
     *
     * @return list<DailyFact>
     */
    public function findActivePublished(?Profession $profession = null): array
    {
        $builder = $this->createQueryBuilder('f')
            ->where('f.active = true')
            ->andWhere('f.status = :status')
            ->setParameter('status', ContentStatus::Published->value)
            ->orderBy('f.key', 'ASC');

        if (null !== $profession) {
            $builder
                ->andWhere('IDENTITY(f.profession) = :profession OR f.profession IS NULL')
                ->setParameter('profession', $profession->getId(), 'uuid');
        } else {
            $builder->andWhere('f.profession IS NULL');
        }

        /** @var list<DailyFact> $result */
        $result = $builder->getQuery()->getResult();

        return $result;
    }

    public function findOneById(string $id): ?DailyFact
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $this->find($uuid);
    }

    /**
     * @return list<DailyFact>
     */
    public function findAllForAdmin(?ContentStatus $status = null): array
    {
        $criteria = null !== $status ? ['status' => $status->value] : [];

        return $this->findBy($criteria, ['key' => 'ASC']);
    }
}
