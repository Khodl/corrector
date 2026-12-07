<?php

namespace App\Ai\Storage;

use App\Ai\AiProviderInterface;
use App\Entity\Ai\RemoteFile;
use App\Entity\Ai\StoredFile;
use App\Repository\Ai\StoredFileRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Mime\MimeTypes;

/**
 * Puts files in the bucket (once per content) and uploads them to providers on demand,
 * reusing a previous upload while it has not expired.
 */
class StoredFileManager
{
    public function __construct(
        private readonly FileBucketInterface $bucket,
        private readonly StoredFileRepository $repository,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Stores a file from the disk (e.g. an uploaded file's temporary path). Not flushed.
     */
    public function import(string $path, ?string $originalName = null, ?string $mimeType = null): StoredFile
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new \InvalidArgumentException(\sprintf('File "%s" cannot be read.', $path));
        }
        $originalName ??= basename($path);
        $sha256 = hash_file('sha256', $path);

        $storedFile = $this->repository->findOneBy(['sha256' => $sha256]);
        if (null !== $storedFile) {
            // Same content already stored: keep a single copy, but make sure it is still in the bucket.
            if (!$this->bucket->has((string) $storedFile->getStoragePath())) {
                $storedFile->setStoragePath($this->bucket->put($path, $sha256, pathinfo($originalName, \PATHINFO_EXTENSION)));
            }

            return $storedFile;
        }

        $storedFile = (new StoredFile())
            ->setOriginalName($originalName)
            ->setMimeType($mimeType ?? self::guessMimeType($path, $originalName))
            ->setSize((int) filesize($path))
            ->setSha256($sha256)
            ->setStoragePath($this->bucket->put($path, $sha256, pathinfo($originalName, \PATHINFO_EXTENSION)));
        $this->entityManager->persist($storedFile);

        return $storedFile;
    }

    /**
     * Stores in-memory content (generated text, fixtures…). Not flushed.
     */
    public function importContent(string $content, string $originalName, ?string $mimeType = null): StoredFile
    {
        $filesystem = new Filesystem();
        $tmp = $filesystem->tempnam(sys_get_temp_dir(), 'ai_');
        try {
            $filesystem->dumpFile($tmp, $content);

            return $this->import($tmp, $originalName, $mimeType);
        } finally {
            $filesystem->remove($tmp);
        }
    }

    /**
     * Content sniffing first; when it only says "text" or "binary", the extension is more precise (.md, .csv…).
     */
    public static function guessMimeType(string $path, string $originalName): string
    {
        $mimeTypes = MimeTypes::getDefault();
        $guessed = $mimeTypes->guessMimeType($path) ?? 'application/octet-stream';
        if (\in_array($guessed, ['text/plain', 'application/octet-stream'], true)) {
            $byExtension = $mimeTypes->getMimeTypes(strtolower(pathinfo($originalName, \PATHINFO_EXTENSION)))[0] ?? null;
            if (null !== $byExtension && ('application/octet-stream' === $guessed || str_starts_with($byExtension, 'text/'))) {
                return $byExtension;
            }
        }

        return $guessed;
    }

    public function localPath(StoredFile $storedFile): string
    {
        return $this->bucket->localPath((string) $storedFile->getStoragePath());
    }

    /**
     * Returns a usable copy of the file on the provider, uploading it if needed. Not flushed.
     */
    public function ensureUploaded(StoredFile $storedFile, AiProviderInterface $provider): RemoteFile
    {
        $now = $this->clock->now();
        $remoteFile = $storedFile->findUsableRemoteFile($provider::getName(), $now);
        if (null !== $remoteFile) {
            return $remoteFile;
        }

        $result = $provider->uploadFile(
            $this->localPath($storedFile),
            (string) $storedFile->getOriginalName(),
            (string) $storedFile->getMimeType(),
        );

        $remoteFile = (new RemoteFile())
            ->setProvider($provider::getName())
            ->setRemoteId($result->remoteId)
            ->setExpiresAt($result->expiresAt)
            ->setRawResponse($result->rawResponse);
        $storedFile->addRemoteFile($remoteFile);
        $this->entityManager->persist($remoteFile);

        return $remoteFile;
    }

    /**
     * Deletes the provider-side copies (the local file stays). Not flushed.
     */
    public function deleteRemoteCopies(StoredFile $storedFile, AiProviderInterface $provider): int
    {
        $count = 0;
        foreach ($storedFile->getRemoteFiles() as $remoteFile) {
            if ($remoteFile->getProvider() !== $provider::getName() || null !== $remoteFile->getDeletedAt()) {
                continue;
            }
            $provider->deleteFile((string) $remoteFile->getRemoteId());
            $remoteFile->setDeletedAt($this->clock->now());
            ++$count;
        }

        return $count;
    }
}
