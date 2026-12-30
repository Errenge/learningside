<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\UploadException;

/**
 * Removes metadata (EXIF/GPS, text chunks, XMP, comments) from images without
 * re-encoding the pixel data. PDF files are passed through unchanged.
 */
final class UploadSanitizer
{
    public function sanitize(string $mimeType, string $contents): string
    {
        return match ($mimeType) {
            'image/jpeg' => $this->sanitizeJpeg($contents),
            'image/png' => $this->sanitizePng($contents),
            'image/webp' => $this->sanitizeWebp($contents),
            'application/pdf' => $this->sanitizePdf($contents),
            default => throw new UploadException('uploads.validation.file_type_invalid'),
        };
    }

    private function sanitizeJpeg(string $bytes): string
    {
        if (!str_starts_with($bytes, "\xFF\xD8")) {
            throw new UploadException('uploads.validation.file_invalid');
        }

        $length = \strlen($bytes);
        $output = "\xFF\xD8";
        $position = 2;
        $seenImageData = false;

        while ($position < $length) {
            if ("\xFF" !== $bytes[$position]) {
                throw new UploadException('uploads.validation.file_invalid');
            }

            while ($position < $length && "\xFF" === $bytes[$position]) {
                ++$position;
            }

            if ($position >= $length) {
                throw new UploadException('uploads.validation.file_invalid');
            }

            $marker = \ord($bytes[$position]);
            ++$position;

            if (0xD9 === $marker) {
                $output .= "\xFF\xD9";
                $seenImageData = true;
                break;
            }

            if (0xDA === $marker) {
                $output .= "\xFF\xDA".substr($bytes, $position);
                $seenImageData = true;
                break;
            }

            if ($position + 2 > $length) {
                throw new UploadException('uploads.validation.file_invalid');
            }

            $segmentLength = (\ord($bytes[$position]) << 8) | \ord($bytes[$position + 1]);

            if ($segmentLength < 2 || $position + $segmentLength > $length) {
                throw new UploadException('uploads.validation.file_invalid');
            }

            $segment = substr($bytes, $position, $segmentLength);
            $keep = true;

            // Drop APP1-APP15 (EXIF, GPS, XMP, ICC, ...) and comments; keep JFIF APP0.
            if (($marker >= 0xE1 && $marker <= 0xEF) || 0xFE === $marker) {
                $keep = false;
            }

            if ($keep) {
                $output .= "\xFF".\chr($marker).$segment;
            }

            $position += $segmentLength;
        }

        if (!$seenImageData) {
            throw new UploadException('uploads.validation.file_invalid');
        }

        return $output;
    }

    private function sanitizePng(string $bytes): string
    {
        $signature = "\x89PNG\r\n\x1A\n";

        if (!str_starts_with($bytes, $signature)) {
            throw new UploadException('uploads.validation.file_invalid');
        }

        $metadata = ['eXIf' => true, 'tEXt' => true, 'zTXt' => true, 'iTXt' => true, 'tIME' => true];
        $length = \strlen($bytes);
        $output = $signature;
        $position = 8;
        $seenHeader = false;
        $seenEnd = false;

        while ($position + 12 <= $length) {
            $unpacked = unpack('Nlength', substr($bytes, $position, 4));

            if (false === $unpacked) {
                throw new UploadException('uploads.validation.file_invalid');
            }

            $lengthValue = $unpacked['length'] ?? null;

            if (!\is_int($lengthValue)) {
                throw new UploadException('uploads.validation.file_invalid');
            }

            $chunkLength = $lengthValue;

            if ($chunkLength > $length - $position - 12) {
                throw new UploadException('uploads.validation.file_invalid');
            }

            $type = substr($bytes, $position + 4, 4);
            $totalLength = 12 + $chunkLength;
            $chunk = substr($bytes, $position, $totalLength);

            if ('IHDR' === $type) {
                $seenHeader = true;
            }

            if ('IEND' === $type) {
                $seenEnd = true;
            }

            if (!isset($metadata[$type])) {
                $output .= $chunk;
            }

            $position += $totalLength;

            if ('IEND' === $type) {
                break;
            }
        }

        if (!$seenHeader || !$seenEnd) {
            throw new UploadException('uploads.validation.file_invalid');
        }

        return $output;
    }

    private function sanitizeWebp(string $bytes): string
    {
        if (\strlen($bytes) < 12 || !str_starts_with($bytes, 'RIFF') || 'WEBP' !== substr($bytes, 8, 4)) {
            throw new UploadException('uploads.validation.file_invalid');
        }

        $length = \strlen($bytes);
        $position = 12;
        $chunks = '';

        while ($position + 8 <= $length) {
            $fourcc = substr($bytes, $position, 4);
            $unpacked = unpack('Vsize', substr($bytes, $position + 4, 4));

            if (false === $unpacked) {
                throw new UploadException('uploads.validation.file_invalid');
            }

            $sizeValue = $unpacked['size'] ?? null;

            if (!\is_int($sizeValue)) {
                throw new UploadException('uploads.validation.file_invalid');
            }

            $size = $sizeValue;

            if ($size > $length - $position - 8) {
                throw new UploadException('uploads.validation.file_invalid');
            }

            $data = substr($bytes, $position + 8, $size);
            $paddedSize = $size + ($size % 2);
            $position += 8 + $paddedSize;

            if ('EXIF' === $fourcc || 'XMP ' === $fourcc) {
                continue;
            }

            if ('VP8X' === $fourcc && '' !== $data) {
                // Clear EXIF (0x08) and XMP (0x04) flags in the VP8X header.
                $data[0] = \chr(\ord($data[0]) & ~0x0C);
            }

            $chunk = $fourcc.pack('V', $size).$data;

            if (1 === $size % 2) {
                $chunk .= "\x00";
            }

            $chunks .= $chunk;
        }

        if ($position !== $length || '' === $chunks) {
            throw new UploadException('uploads.validation.file_invalid');
        }

        return 'RIFF'.pack('V', 4 + \strlen($chunks)).'WEBP'.$chunks;
    }

    private function sanitizePdf(string $bytes): string
    {
        if (!str_starts_with($bytes, '%PDF-') || !str_contains($bytes, '%%EOF')) {
            throw new UploadException('uploads.validation.file_invalid');
        }

        return $bytes;
    }
}
