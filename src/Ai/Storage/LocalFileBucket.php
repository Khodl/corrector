<?php

namespace App\Ai\Storage;

use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Content-addressed bucket on the local disk: "ab/cd/abcd…ef.pdf".
 */
#[AsAlias(FileBucketInterface::class)]
final class LocalFileBucket implements FileBucketInterface
{
    private readonly Filesystem $filesystem;

    public function __construct(
        #[Autowire('%app.ai.bucket_dir%')]
        private readonly string $rootDir,
    ) {
        $this->filesystem = new Filesystem();
    }

    public function put(string $sourcePath, string $sha256, string $extension): string
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $sha256)) {
            throw new \InvalidArgumentException('Invalid SHA-256 hash.');
        }
        $extension = strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', $extension));
        $key = substr($sha256, 0, 2).'/'.substr($sha256, 2, 2).'/'.$sha256.('' !== $extension ? '.'.$extension : '');

        if (!$this->has($key)) {
            $this->filesystem->copy($sourcePath, $this->localPath($key));
        }

        return $key;
    }

    public function has(string $key): bool
    {
        return is_file($this->localPath($key));
    }

    public function localPath(string $key): string
    {
        if (str_contains($key, '..') || str_starts_with($key, '/')) {
            throw new \InvalidArgumentException(\sprintf('Invalid bucket key "%s".', $key));
        }

        return rtrim($this->rootDir, '/').'/'.$key;
    }

    public function delete(string $key): void
    {
        $this->filesystem->remove($this->localPath($key));
    }
}
