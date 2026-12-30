<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Exception\UploadException;
use App\Service\UploadSanitizer;
use App\Tests\Support\UploadFixtures;
use PHPUnit\Framework\TestCase;

final class UploadSanitizerTest extends TestCase
{
    public function testJpegStripsExifAndCommentsButKeepsImageData(): void
    {
        $sanitized = (new UploadSanitizer())->sanitize('image/jpeg', UploadFixtures::jpeg());

        self::assertStringStartsWith("\xFF\xD8", $sanitized);
        self::assertStringContainsString('JFIF', $sanitized);
        self::assertStringNotContainsString('Exif', $sanitized);
        self::assertStringNotContainsString('GPSDATA', $sanitized);
        self::assertStringNotContainsString('hidden comment', $sanitized);
        self::assertStringContainsString("\xFF\xDA", $sanitized);
        self::assertStringEndsWith("\xFF\xD9", $sanitized);
    }

    public function testPngStripsTextAndExifChunks(): void
    {
        $sanitized = (new UploadSanitizer())->sanitize('image/png', UploadFixtures::png('Geheime Metadaten'));

        self::assertStringStartsWith("\x89PNG", $sanitized);
        self::assertStringContainsString('IHDR', $sanitized);
        self::assertStringContainsString('IDAT', $sanitized);
        self::assertStringContainsString('IEND', $sanitized);
        self::assertStringNotContainsString('tEXt', $sanitized);
        self::assertStringNotContainsString('eXIf', $sanitized);
        self::assertStringNotContainsString('Geheime Metadaten', $sanitized);
    }

    public function testWebpStripsExifAndXmpAndUpdatesHeader(): void
    {
        $sanitized = (new UploadSanitizer())->sanitize('image/webp', UploadFixtures::webp());

        self::assertStringStartsWith('RIFF', $sanitized);
        self::assertSame('WEBP', substr($sanitized, 8, 4));
        self::assertStringNotContainsString('EXIF', $sanitized);
        self::assertStringNotContainsString('XMP ', $sanitized);
        self::assertStringNotContainsString('GPSDATA', $sanitized);
        self::assertStringContainsString('VP8L', $sanitized);
        $unpacked = unpack('Vsize', substr($sanitized, 4, 4));
        self::assertIsArray($unpacked);
        self::assertSame(\strlen($sanitized) - 8, $unpacked['size']);
        $vp8xPos = strpos($sanitized, 'VP8X');
        self::assertIsInt($vp8xPos);
        $flags = \ord($sanitized[$vp8xPos + 8]);
        self::assertSame(0, $flags & 0x0C);
    }

    public function testPdfIsPassedThrough(): void
    {
        $pdf = UploadFixtures::pdf();

        self::assertSame($pdf, (new UploadSanitizer())->sanitize('application/pdf', $pdf));
    }

    public function testInvalidImageDataIsRejected(): void
    {
        $this->expectException(UploadException::class);
        (new UploadSanitizer())->sanitize('image/png', 'not a png');
    }

    public function testMinimalInvalidJpegAndPdfAreRejected(): void
    {
        $sanitizer = new UploadSanitizer();

        try {
            $sanitizer->sanitize('image/jpeg', "\xFF\xD8");
            self::fail('Expected UploadException for truncated JPEG.');
        } catch (UploadException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(UploadException::class);
        $sanitizer->sanitize('application/pdf', '%PDF-1.4');
    }
}
