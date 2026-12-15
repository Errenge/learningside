<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Profession;
use App\Entity\Topic;
use App\Enum\TopicArea;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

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
