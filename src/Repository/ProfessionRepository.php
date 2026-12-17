<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Profession;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Profession>
 */
final class ProfessionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Profession::class);
    }

    public function findOneBySlug(string $slug): ?Profession
    {
        return $this->findOneBy(['slug' => $slug]);
    }

    public function findOneById(string $id): ?Profession
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $this->find($uuid);
    }

    /**
     * @return list<Profession>
     */
    public function findAllForAdmin(): array
    {
        return $this->findBy([], ['name' => 'ASC']);
    }

    /**
     * @return list<Profession>
     */
    public function findActive(): array
    {
        return $this->findBy(['active' => true], ['name' => 'ASC']);
    }

    /**
     * MVP default: with several active professions the first one (by name) is used
     * until a profession switcher exists. Documented in docs/07-daily-facts.md.
     */
    public function findDefault(): ?Profession
    {
        return $this->findActive()[0] ?? null;
    }
}
