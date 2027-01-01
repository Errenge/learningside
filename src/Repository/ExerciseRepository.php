<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Exercise;
use App\Entity\Lesson;
use App\Entity\Topic;
use App\Entity\Upload;
use App\Enum\ContentStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Exercise>
 */
final class ExerciseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Exercise::class);
    }

    public function findOneById(string $id): ?Exercise
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $this->find($uuid);
    }

    public function findOneByTopicAndSlug(Topic $topic, string $slug): ?Exercise
    {
        return $this->findOneBy(['topic' => $topic, 'slug' => $slug]);
    }

    public function findOneByLessonAndSlug(Lesson $lesson, string $slug): ?Exercise
    {
        return $this->findOneBy(['lesson' => $lesson, 'slug' => $slug]);
    }

    /**
     * @return list<Exercise>
     */
    public function findPublishedByLesson(Lesson $lesson): array
    {
        return $this->findBy(
            ['lesson' => $lesson, 'status' => ContentStatus::Published->value],
            ['createdAt' => 'ASC'],
        );
    }

    /**
     * Exercises created from a given upload (reproducible origin).
     *
     * @return list<Exercise>
     */
    public function findByCreatedFromUpload(Upload $upload): array
    {
        /** @var list<Exercise> $result */
        $result = $this->findBy(['createdFromUpload' => $upload], ['createdAt' => 'ASC']);

        return $result;
    }

    /**
     * @return list<Exercise>
     */
    public function findPublishedByTopic(Topic $topic): array
    {
        return $this->findBy(
            ['topic' => $topic, 'status' => ContentStatus::Published->value],
            ['createdAt' => 'ASC'],
        );
    }

    /**
     * @return list<Exercise>
     */
    public function findAllForAdmin(?ContentStatus $status = null): array
    {
        $builder = $this->createQueryBuilder('e')
            ->leftJoin('e.sourceExercise', 's')
            ->addSelect('s')
            ->leftJoin('e.createdFromUpload', 'u')
            ->addSelect('u')
            ->orderBy('e.updatedAt', 'DESC')
            ->addOrderBy('e.slug', 'ASC');

        if (null !== $status) {
            $builder->where('e.status = :status')->setParameter('status', $status->value);
        }

        /** @var list<Exercise> $result */
        $result = $builder->getQuery()->getResult();

        return $result;
    }

    /**
     * Exercises that were promoted from the given source exercise.
     *
     * @return list<Exercise>
     */
    public function findDerivedFrom(Exercise $sourceExercise): array
    {
        return $this->findBy(['sourceExercise' => $sourceExercise], ['createdAt' => 'ASC', 'slug' => 'ASC']);
    }

    /**
     * Published exercises whose lesson is published as well (used for progress/pool).
     *
     * @return list<Exercise>
     */
    public function findPublishedWithPublishedLesson(): array
    {
        $builder = $this->createQueryBuilder('e')
            ->join('e.lesson', 'l')
            ->join('e.topic', 't')
            ->join('t.profession', 'p')
            ->where('e.status = :published')
            ->andWhere('l.status = :published')
            ->andWhere('p.active = true')
            ->orderBy('p.name', 'ASC')
            ->addOrderBy('t.sortOrder', 'ASC')
            ->addOrderBy('t.title', 'ASC')
            ->addOrderBy('l.sortOrder', 'ASC')
            ->addOrderBy('l.title', 'ASC')
            ->addOrderBy('e.createdAt', 'ASC')
            ->addOrderBy('e.slug', 'ASC')
            ->setParameter('published', ContentStatus::Published->value);

        /** @var list<Exercise> $result */
        $result = $builder->getQuery()->getResult();

        return $result;
    }
}
