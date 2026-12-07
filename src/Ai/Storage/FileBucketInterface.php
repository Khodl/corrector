<?php

namespace App\Ai\Storage;

/**
 * Where the files sent to AI providers are kept, addressed by a relative key.
 * The local implementation can be swapped for an object storage (S3, GCS…).
 */
interface FileBucketInterface
{
    /**
     * Copies the file into the bucket under a key derived from its content.
     *
     * @return string the key
     */
    public function put(string $sourcePath, string $sha256, string $extension): string;

    public function has(string $key): bool;

    /** A local path to read the file from. */
    public function localPath(string $key): string;

    public function delete(string $key): void;
}
