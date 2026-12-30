<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Uuid;

/**
 * Stores uploaded files privately outside the webroot using random UUID names.
 */
final class UploadStorage
{
    public function __construct(
        #[Autowire('%app.upload_dir%')]
        private readonly string $uploadDir,
    ) {
    }

    public function store(string $contents): string
    {
        $this->ensureDirectory();
        $storedPath = Uuid::v4()->toRfc4122();
        $target = $this->path($storedPath);

        if (false === file_put_contents($target, $contents, \LOCK_EX)) {
            throw new \RuntimeException('Could not write uploaded file.');
        }

        @chmod($target, 0600);

        return $storedPath;
    }

    public function path(string $storedPath): string
    {
        if (!Uuid::isValid($storedPath)) {
            throw new \InvalidArgumentException('Invalid stored upload path.');
        }

        return rtrim($this->uploadDir, '/\\').\DIRECTORY_SEPARATOR.$storedPath;
    }

    public function delete(string $storedPath): void
    {
        $path = $this->path($storedPath);

        if (is_file($path)) {
            @unlink($path);
        }
    }

    public function exists(string $storedPath): bool
    {
        return is_file($this->path($storedPath));
    }

    private function ensureDirectory(): void
    {
        if (!is_dir($this->uploadDir) && !mkdir($this->uploadDir, 0770, true) && !is_dir($this->uploadDir)) {
            throw new \RuntimeException('Could not create upload directory.');
        }
    }
}
