<?php

namespace App\Entity\Ai;

use App\Entity\File\StoredFile;
use App\Entity\Trait\TimestampableTrait;
use App\Entity\Trait\UuidTrait;
use App\Repository\Ai\RemoteFileRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A stored file once uploaded to a provider's file storage (e.g. the Anthropic Files API),
 * with the provider's raw answer to the upload. createdAt is the upload time.
 */
#[ORM\Entity(repositoryClass: RemoteFileRepository::class)]
#[ORM\Index(columns: ['provider', 'remote_id'])]
class RemoteFile
{
    use UuidTrait;
    use TimestampableTrait;

    #[ORM\ManyToOne(inversedBy: 'remoteFiles')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?StoredFile $storedFile = null;

    #[ORM\Column(length: 50)]
    private ?string $provider = null;

    /** The provider's file id (e.g. "file_011C…"). */
    #[ORM\Column(length: 255)]
    private ?string $remoteId = null;

    /** Null when the provider keeps the file until it is deleted. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $expiresAt = null;

    /** Set when the copy was deleted on the provider side. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $rawResponse = [];

    public function getStoredFile(): ?StoredFile
    {
        return $this->storedFile;
    }

    public function setStoredFile(?StoredFile $storedFile): static
    {
        $this->storedFile = $storedFile;

        return $this;
    }

    public function getProvider(): ?string
    {
        return $this->provider;
    }

    public function setProvider(string $provider): static
    {
        $this->provider = $provider;

        return $this;
    }

    public function getRemoteId(): ?string
    {
        return $this->remoteId;
    }

    public function setRemoteId(string $remoteId): static
    {
        $this->remoteId = $remoteId;

        return $this;
    }

    public function getExpiresAt(): ?\DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function setExpiresAt(?\DateTimeImmutable $expiresAt): static
    {
        $this->expiresAt = $expiresAt;

        return $this;
    }

    public function getDeletedAt(): ?\DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function setDeletedAt(?\DateTimeImmutable $deletedAt): static
    {
        $this->deletedAt = $deletedAt;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getRawResponse(): array
    {
        return $this->rawResponse;
    }

    /**
     * @param array<string, mixed> $rawResponse
     */
    public function setRawResponse(array $rawResponse): static
    {
        $this->rawResponse = $rawResponse;

        return $this;
    }

    /**
     * Still on the provider and not about to expire (a 10-minute margin covers a slow request).
     */
    public function isUsableAt(\DateTimeImmutable $now): bool
    {
        if (null !== $this->deletedAt) {
            return false;
        }

        return null === $this->expiresAt || $this->expiresAt > $now->modify('+10 minutes');
    }
}
