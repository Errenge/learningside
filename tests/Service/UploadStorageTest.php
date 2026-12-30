<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\UploadStorage;
use PHPUnit\Framework\TestCase;

final class UploadStorageTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/learningside-storage-test-'.bin2hex(random_bytes(6));
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
    }

    public function testStoresAndDeletesFile(): void
    {
        $storage = new UploadStorage($this->dir);
        $storedPath = $storage->store('payload');

        self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $storedPath);
        self::assertTrue($storage->exists($storedPath));
        self::assertSame('payload', file_get_contents($storage->path($storedPath)));
        $storage->delete($storedPath);
        self::assertFalse($storage->exists($storedPath));
    }

    public function testRejectsPathTraversalAndInvalidNames(): void
    {
        $storage = new UploadStorage($this->dir);

        foreach (['../secret', '..', '.', 'sub/file', '', 'not-a-uuid'] as $invalid) {
            try {
                $storage->path($invalid);
                self::fail(\sprintf('Expected InvalidArgumentException for "%s".', $invalid));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
