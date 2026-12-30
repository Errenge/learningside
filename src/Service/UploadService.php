<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Upload;
use App\Entity\User;
use App\Exception\UploadException;
use App\Repository\UploadRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Mime\MimeTypes;

/**
 * Validates uploaded files (MIME + extension, size, quota), strips metadata
 * and stores them privately outside the webroot.
 */
final class UploadService
{
    /**
     * Allowed MIME type => allowed lowercase extensions.
     *
     * @var array<string, list<string>>
     */
    private const array ALLOWED_TYPES = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
        'application/pdf' => ['pdf'],
    ];

    /**
     * @var array<string, string>
     */
    private const array MIME_ALIASES = [
        'image/jpg' => 'image/jpeg',
        'image/pjpeg' => 'image/jpeg',
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UploadRepository $uploads,
        private readonly UploadStorage $storage,
        private readonly UploadSanitizer $sanitizer,
        #[Autowire('%app.upload_max_bytes%')]
        private readonly int $maxBytes,
        #[Autowire('%app.upload_user_quota%')]
        private readonly int $userQuota,
    ) {
    }

    public function create(User $uploader, ?UploadedFile $file, ?string $note, bool $rightsConfirmed): Upload
    {
        if (!$rightsConfirmed) {
            throw new UploadException('uploads.validation.rights_required');
        }

        if (null === $file || !$file->isValid()) {
            throw new UploadException('uploads.validation.file_required');
        }

        if ($this->uploads->countQuotaRelevantByUploader($uploader) >= $this->userQuota) {
            throw new UploadException('uploads.validation.quota_exceeded');
        }

        $size = $file->getSize();

        if (false === $size || $size <= 0) {
            throw new UploadException('uploads.validation.file_invalid');
        }

        if ($size > $this->maxBytes) {
            throw new UploadException('uploads.validation.file_too_large');
        }

        $originalName = $this->sanitizeOriginalName($file->getClientOriginalName());
        $extension = strtolower(pathinfo($originalName, \PATHINFO_EXTENSION));
        $guessedMime = MimeTypes::getDefault()->guessMimeType($file->getPathname());

        if (null === $guessedMime) {
            throw new UploadException('uploads.validation.file_type_invalid');
        }

        $mimeType = self::MIME_ALIASES[$guessedMime] ?? $guessedMime;

        if (!isset(self::ALLOWED_TYPES[$mimeType]) || !\in_array($extension, self::ALLOWED_TYPES[$mimeType], true)) {
            throw new UploadException('uploads.validation.file_type_invalid');
        }

        $contents = file_get_contents($file->getPathname());

        if (false === $contents) {
            throw new UploadException('uploads.validation.file_invalid');
        }

        $sanitized = $this->sanitizer->sanitize($mimeType, $contents);

        if (\strlen($sanitized) > $this->maxBytes) {
            throw new UploadException('uploads.validation.file_too_large');
        }

        $storedPath = $this->storage->store($sanitized);

        try {
            $upload = new Upload(
                $uploader,
                $originalName,
                $storedPath,
                $mimeType,
                \strlen($sanitized),
                $note,
                new \DateTimeImmutable(),
            );
            $this->entityManager->persist($upload);
            $this->entityManager->flush();
        } catch (\Throwable $exception) {
            $this->storage->delete($storedPath);

            throw $exception;
        }

        return $upload;
    }

    private function sanitizeOriginalName(string $name): string
    {
        $name = str_replace('\\', '/', $name);
        $name = basename($name);
        $cleaned = preg_replace('/[\x00-\x1F\x7F]/u', '', $name);
        $name = trim(\is_string($cleaned) ? $cleaned : 'upload');

        if ('' === $name) {
            $name = 'upload';
        }

        return mb_substr($name, 0, 255);
    }
}
