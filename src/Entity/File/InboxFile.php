<?php

namespace App\Entity\File;

use App\Entity\Trait\TimestampableTrait;
use App\Entity\Trait\UuidTrait;
use App\Repository\File\InboxFileRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A file waiting in the inbox: uploaded (alone or in a ZIP) but not yet attached to anything.
 * Once attached (e.g. to a submission), it leaves the inbox; its stored file stays where it was attached.
 */
#[ORM\Entity(repositoryClass: InboxFileRepository::class)]
#[ORM\Index(fields: ['createdAt'])]
class InboxFile
{
    use UuidTrait;
    use TimestampableTrait;

    #[ORM\ManyToOne(targetEntity: StoredFile::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?StoredFile $storedFile = null;

    /** The name it was uploaded with (the stored file keeps the name of its first upload). */
    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private ?string $fileName = null;

    /**
     * Where it came from, when it was unpacked from an archive: "rendus-tp3.zip › Dupré Élodie_123_assignsubmission_file_/copie.pdf".
     * Folder names often tell whose file it is.
     */
    #[ORM\Column(length: 1000, nullable: true)]
    #[Assert\Length(max: 1000)]
    private ?string $origin = null;

    public function getStoredFile(): ?StoredFile
    {
        return $this->storedFile;
    }

    public function setStoredFile(StoredFile $storedFile): static
    {
        $this->storedFile = $storedFile;

        return $this;
    }

    public function getFileName(): ?string
    {
        return $this->fileName;
    }

    public function setFileName(string $fileName): static
    {
        $this->fileName = $fileName;

        return $this;
    }

    public function getOrigin(): ?string
    {
        return $this->origin;
    }

    public function setOrigin(?string $origin): static
    {
        $this->origin = $origin;

        return $this;
    }
}
