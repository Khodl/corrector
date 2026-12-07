<?php

namespace App\Tests\Ai\Storage;

use App\Ai\Storage\LocalFileBucket;
use App\Ai\Storage\StoredFileManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class LocalFileBucketTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/ai_bucket_'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    public function testStoresUnderAContentAddressedKey(): void
    {
        $source = $this->root.'-source.txt';
        file_put_contents($source, 'Énoncé du devoir');
        $sha = hash_file('sha256', $source);
        $bucket = new LocalFileBucket($this->root);

        $key = $bucket->put($source, $sha, 'TXT');
        unlink($source);

        self::assertSame(substr($sha, 0, 2).'/'.substr($sha, 2, 2).'/'.$sha.'.txt', $key);
        self::assertTrue($bucket->has($key));
        self::assertSame('Énoncé du devoir', file_get_contents($bucket->localPath($key)));

        $bucket->delete($key);
        self::assertFalse($bucket->has($key));
    }

    public function testRejectsKeysOutsideTheBucket(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new LocalFileBucket($this->root))->localPath('../../.env.local');
    }

    public function testMimeTypeUsesTheExtensionForPlainText(): void
    {
        $path = $this->root.'-notes';
        file_put_contents($path, "nom;note\nZoé;15\n");

        self::assertSame('text/csv', StoredFileManager::guessMimeType($path, 'notes.csv'));
        self::assertSame('text/plain', StoredFileManager::guessMimeType($path, 'notes'));
        unlink($path);
    }
}
