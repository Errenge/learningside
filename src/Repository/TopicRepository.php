<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Profession;
use App\Entity\Topic;
use App\Enum\TopicArea;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Topic>
 */
final class TopicRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Topic::class);
    }

    public function findOneByProfessionAndSlug(Profession $profession, string $slug): ?Topic
    {
        return $this->findOneBy(['profession' => $profession, 'slug' => $slug]);
    }

    /**
     * Finds a topic by slug - the slug must be unique.
     */
    public function findOneBySlug(string $slug): ?Topic
    {
        $topics = $this->findBy(['slug' => $slug], ['sortOrder' => 'ASC'], 2);

        if (\count($topics) > 1) {
            throw new \RuntimeException(\sprintf('Topic slug "%s" is not unique. Please pass a unique topic slug.', $slug));
        }

        return $topics[0] ?? null;
    }

    public function findOneById(string $id): ?Topic
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $this->find($uuid);
    }

    /**
     * @return list<Topic>
     */
    public function findAllForAdmin(): array
    {
        $builder = $this->createQueryBuilder('t')
            ->join('t.profession', 'p')
            ->orderBy('p.name', 'ASC')
            ->addOrderBy('t.sortOrder', 'ASC')
            ->addOrderBy('t.title', 'ASC');

        /** @var list<Topic> $result */
        $result = $builder->getQuery()->getResult();

        return $result;
    }

    /**
     * @return list<Topic>
     */
    public function findForProfessionByArea(Profession $profession, TopicArea $area): array
    {
        return $this->findBy(
            ['profession' => $profession, 'area' => $area->value],
            ['sortOrder' => 'ASC', 'title' => 'ASC'],
        );
    }
}
