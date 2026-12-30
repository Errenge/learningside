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
        /** @var list<Upload> $result */
        $result = $this->findBy(['uploadedBy' => $uploader], ['createdAt' => 'DESC']);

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
}
