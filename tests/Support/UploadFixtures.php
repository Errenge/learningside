<?php

declare(strict_types=1);

namespace App\Tests\Support;

final class UploadFixtures
{
    public static function png(string $metadataText = 'Geheime Metadaten'): string
    {
        $signature = "\x89PNG\r\n\x1A\n";
        $ihdr = pack('NNCCCCC', 1, 1, 8, 2, 0, 0, 0);
        $chunks = self::pngChunk('IHDR', $ihdr);
        $chunks .= self::pngChunk('tEXt', "Comment\0".$metadataText);
        $chunks .= self::pngChunk('eXIf', 'EXIF-'.$metadataText);
        $chunks .= self::pngChunk('IDAT', 'pixeldata');
        $chunks .= self::pngChunk('IEND', '');

        return $signature.$chunks;
    }

    public static function jpeg(): string
    {
        $app0 = "\x00\x01JFIF";
        $app1 = "Exif\0\0GPSDATA";
        $comment = 'hidden comment';

        return "\xFF\xD8"
            .self::jpegSegment(0xE0, $app0)
            .self::jpegSegment(0xE1, $app1)
            .self::jpegSegment(0xFE, $comment)
            ."\xFF\xDA\x00\x02\x01\x01\x00\x00"
            ."\xFF\xD9";
    }

    public static function webp(): string
    {
        $vp8x = "\x0C".str_repeat("\x00", 9);
        $exif = 'EXIF-GPSDATA';
        $xmp = 'XMPDATA';
        $vp8l = 'PIXELDATA';

        $chunks = self::webpChunk('VP8X', $vp8x)
            .self::webpChunk('EXIF', $exif)
            .self::webpChunk('XMP ', $xmp)
            .self::webpChunk('VP8L', $vp8l);

        return 'RIFF'.pack('V', 4 + \strlen($chunks)).'WEBP'.$chunks;
    }

    public static function pdf(string $text = 'Test PDF'): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n".$text."\n%%EOF\n";
    }

    public static function tempFile(string $filename, string $contents): string
    {
        $dir = sys_get_temp_dir().'/learningside-upload-test-'.bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);
        $path = $dir.'/'.$filename;
        file_put_contents($path, $contents);

        return $path;
    }

    private static function pngChunk(string $type, string $data): string
    {
        return pack('N', \strlen($data)).$type.$data.pack('N', crc32($type.$data));
    }

    private static function jpegSegment(int $marker, string $data): string
    {
        return "\xFF".\chr($marker).pack('n', \strlen($data) + 2).$data;
    }

    private static function webpChunk(string $fourcc, string $data): string
    {
        $chunk = $fourcc.pack('V', \strlen($data)).$data;

        if (1 === \strlen($data) % 2) {
            $chunk .= "\x00";
        }

        return $chunk;
    }
}
