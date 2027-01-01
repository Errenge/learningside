<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Upload;
use App\Entity\User;
use App\Enum\UploadStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Upload>
 */
final class UploadRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Upload::class);
    }

    public function findOneById(string $id): ?Upload
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $this->find($uuid);
    }

    /**
     * @return list<Upload>
     */
    public function findByUploader(User $uploader): array
    {
        $builder = $this->createQueryBuilder('u')
            ->leftJoin('u.uploadedBy', 'uploader')
            ->addSelect('uploader')
            ->leftJoin('u.profession', 'profession')
            ->addSelect('profession')
            ->leftJoin('u.topic', 'topic')
            ->addSelect('topic')
            ->andWhere('u.uploadedBy = :uploader')
            ->setParameter('uploader', $uploader->getId(), 'uuid')
            ->orderBy('u.createdAt', 'DESC');

        /** @var list<Upload> $result */
        $result = $builder->getQuery()->getResult();

        return $result;
    }

    /**
     * Counts uploads that still count against the user's quota
     * (new, in review or converted; archived and rejected do not count).
     */
    public function countQuotaRelevantByUploader(User $uploader): int
    {
        return (int) $this->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->andWhere('u.uploadedBy = :uploader')
            ->andWhere('u.status IN (:statuses)')
            ->setParameter('uploader', $uploader->getId(), 'uuid')
            ->setParameter('statuses', [UploadStatus::New->value, UploadStatus::InReview->value, UploadStatus::Converted->value])
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * All uploads for the review queue, optionally filtered by status.
     *
     * @return list<Upload>
     */
    public function findForReview(?UploadStatus $status = null): array
    {
        $builder = $this->createQueryBuilder('u')
            ->leftJoin('u.uploadedBy', 'uploader')
            ->addSelect('uploader')
            ->leftJoin('u.assignedTo', 'assignee')
            ->addSelect('assignee')
            ->leftJoin('u.profession', 'profession')
            ->addSelect('profession')
            ->leftJoin('u.topic', 'topic')
            ->addSelect('topic')
            ->orderBy('u.createdAt', 'DESC');

        if (null !== $status) {
            $builder->andWhere('u.status = :status')->setParameter('status', $status->value);
        }

        /** @var list<Upload> $result */
        $result = $builder->getQuery()->getResult();

        return $result;
    }
}
