<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Exception\UploadException;
use App\Repository\UploadRepository;
use App\Service\UploadSanitizer;
use App\Service\UploadService;
use App\Service\UploadStorage;
use App\Tests\Support\DatabaseKernelTestCase;
use App\Tests\Support\UploadFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class UploadServiceTest extends DatabaseKernelTestCase
{
    public function testCreatesSanitizedUploadAndSanitizesOriginalName(): void
    {
        $uploader = $this->createUser('user@example.com', 'SicheresPasswort1!');
        $service = $this->createService(maxBytes: 100000, quota: 2);
        $path = UploadFixtures::tempFile('klausur.png', UploadFixtures::png('GPS-Geheim'));

        try {
            $upload = $service->create($uploader, new UploadedFile($path, '..\\..\\klausur.png', 'image/png', null, true), 'Meine Notiz', true);
        } finally {
            @unlink($path);
        }

        self::assertSame('klausur.png', $upload->getOriginalName());
        self::assertSame('image/png', $upload->getMimeType());
        self::assertSame('Meine Notiz', $upload->getNote());
        self::assertStringNotContainsString('GPS-Geheim', (string) file_get_contents($this->uploadDir().'/'.$upload->getStoredPath()));
    }

    public function testRejectsMismatchedExtensionAndWrongType(): void
    {
        $uploader = $this->createUser('user@example.com', 'SicheresPasswort1!');
        $service = $this->createService(maxBytes: 100000, quota: 2);

        $pngPath = UploadFixtures::tempFile('foto.jpg', UploadFixtures::png());

        try {
            $service->create($uploader, new UploadedFile($pngPath, 'foto.jpg', 'image/jpeg', null, true), null, true);
            self::fail('Expected UploadException for extension/MIME mismatch.');
        } catch (UploadException $exception) {
            self::assertSame('uploads.validation.file_type_invalid', $exception->getMessageKey());
        } finally {
            @unlink($pngPath);
        }

        $pdfPath = UploadFixtures::tempFile('script.php', UploadFixtures::pdf());

        try {
            $service->create($uploader, new UploadedFile($pdfPath, 'script.php', 'application/pdf', null, true), null, true);
            self::fail('Expected UploadException for disallowed extension.');
        } catch (UploadException $exception) {
            self::assertSame('uploads.validation.file_type_invalid', $exception->getMessageKey());
        } finally {
            @unlink($pdfPath);
        }

        self::assertSame(0, $this->service(UploadRepository::class)->count([]));
    }

    public function testRejectsTooLargeIncompleteRightsAndQuota(): void
    {
        $uploader = $this->createUser('user@example.com', 'SicheresPasswort1!');
        $service = $this->createService(maxBytes: 20, quota: 1);

        $smallPath = UploadFixtures::tempFile('small.png', UploadFixtures::png());

        try {
            $service->create($uploader, new UploadedFile($smallPath, 'small.png', 'image/png', null, true), null, false);
            self::fail('Expected UploadException for missing rights confirmation.');
        } catch (UploadException $exception) {
            self::assertSame('uploads.validation.rights_required', $exception->getMessageKey());
        }

        try {
            $service->create($uploader, new UploadedFile($smallPath, 'small.png', 'image/png', null, true), null, true);
            self::fail('Expected UploadException for oversized file.');
        } catch (UploadException $exception) {
            self::assertSame('uploads.validation.file_too_large', $exception->getMessageKey());
        } finally {
            @unlink($smallPath);
        }

        $quotaService = $this->createService(maxBytes: 100000, quota: 1);
        $firstPath = UploadFixtures::tempFile('first.png', UploadFixtures::png());

        try {
            $quotaService->create($uploader, new UploadedFile($firstPath, 'first.png', 'image/png', null, true), null, true);
        } finally {
            @unlink($firstPath);
        }

        $secondPath = UploadFixtures::tempFile('second.png', UploadFixtures::png());

        try {
            $quotaService->create($uploader, new UploadedFile($secondPath, 'second.png', 'image/png', null, true), null, true);
            self::fail('Expected UploadException for quota.');
        } catch (UploadException $exception) {
            self::assertSame('uploads.validation.quota_exceeded', $exception->getMessageKey());
        } finally {
            @unlink($secondPath);
        }

        self::assertSame(1, $this->service(UploadRepository::class)->count([]));
    }

    private function createService(int $maxBytes, int $quota): UploadService
    {
        return new UploadService(
            $this->service(EntityManagerInterface::class),
            $this->service(UploadRepository::class),
            $this->service(UploadStorage::class),
            $this->service(UploadSanitizer::class),
            $maxBytes,
            $quota,
        );
    }

    private function uploadDir(): string
    {
        return self::getContainer()->getParameter('app.upload_dir');
    }
}
