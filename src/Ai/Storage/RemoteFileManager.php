<?php

namespace App\Ai\Storage;

use App\Ai\AiProviderInterface;
use App\Entity\Ai\RemoteFile;
use App\Entity\File\StoredFile;
use App\File\FileStorage;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Sends stored files to AI providers on demand, reusing a previous upload while it has not expired.
 */
class RemoteFileManager
{
    public function __construct(
        private readonly FileStorage $fileStorage,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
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
            $this->fileStorage->localPath($storedFile),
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
     * Deletes the provider-side copies (the stored file stays). Not flushed.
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
