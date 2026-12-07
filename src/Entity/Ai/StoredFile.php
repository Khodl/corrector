<?php

namespace App\Entity\Ai;

use App\Entity\Trait\TimestampableTrait;
use App\Entity\Trait\UuidTrait;
use App\Repository\Ai\StoredFileRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * A file kept in the local bucket (var/ai/files), identified by its content hash:
 * the same content is stored once, whatever its name.
 */
#[ORM\Entity(repositoryClass: StoredFileRepository::class)]
class StoredFile
{
    use UuidTrait;
    use TimestampableTrait;

    #[ORM\Column(length: 255)]
    private ?string $originalName = null;

    #[ORM\Column(length: 127)]
    private ?string $mimeType = null;

    #[ORM\Column]
    private ?int $size = null;

    /** SHA-256 of the content, hex. */
    #[ORM\Column(length: 64, unique: true)]
    private ?string $sha256 = null;

    /** Path relative to the bucket root. */
    #[ORM\Column(length: 255)]
    private ?string $storagePath = null;

    /**
     * Copies of this file sent to external providers.
     *
     * @var Collection<int, RemoteFile>
     */
    #[ORM\OneToMany(targetEntity: RemoteFile::class, mappedBy: 'storedFile', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'DESC'])]
    private Collection $remoteFiles;

    public function __construct()
    {
        $this->remoteFiles = new ArrayCollection();
    }

    public function getOriginalName(): ?string
    {
        return $this->originalName;
    }

    public function setOriginalName(string $originalName): static
    {
        $this->originalName = $originalName;

        return $this;
    }

    public function getMimeType(): ?string
    {
        return $this->mimeType;
    }

    public function setMimeType(string $mimeType): static
    {
        $this->mimeType = $mimeType;

        return $this;
    }

    public function getSize(): ?int
    {
        return $this->size;
    }

    public function setSize(int $size): static
    {
        $this->size = $size;

        return $this;
    }

    public function getSha256(): ?string
    {
        return $this->sha256;
    }

    public function setSha256(string $sha256): static
    {
        $this->sha256 = $sha256;

        return $this;
    }

    public function getStoragePath(): ?string
    {
        return $this->storagePath;
    }

    public function setStoragePath(string $storagePath): static
    {
        $this->storagePath = $storagePath;

        return $this;
    }

    /**
     * @return Collection<int, RemoteFile>
     */
    public function getRemoteFiles(): Collection
    {
        return $this->remoteFiles;
    }

    public function addRemoteFile(RemoteFile $remoteFile): static
    {
        if (!$this->remoteFiles->contains($remoteFile)) {
            $this->remoteFiles->add($remoteFile);
            $remoteFile->setStoredFile($this);
        }

        return $this;
    }

    public function removeRemoteFile(RemoteFile $remoteFile): static
    {
        $this->remoteFiles->removeElement($remoteFile);

        return $this;
    }

    /**
     * The most recent copy on this provider that has not expired, if any.
     */
    public function findUsableRemoteFile(string $provider, \DateTimeImmutable $now): ?RemoteFile
    {
        $best = null;
        foreach ($this->remoteFiles as $remoteFile) {
            if ($remoteFile->getProvider() !== $provider || !$remoteFile->isUsableAt($now)) {
                continue;
            }
            if (null === $best || $remoteFile->getCreatedAt() > $best->getCreatedAt()) {
                $best = $remoteFile;
            }
        }

        return $best;
    }

    public function __toString(): string
    {
        return (string) $this->originalName;
    }
}
