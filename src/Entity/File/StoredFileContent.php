<?php

namespace App\Entity\File;

use App\Entity\Trait\UuidTrait;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The bytes of a StoredFile (BYTEA on PostgreSQL), in their own table so that they are only loaded when read.
 */
#[ORM\Entity]
class StoredFileContent
{
    use UuidTrait;

    /** @var resource|string|null a stream when loaded from the database, a string when set */
    #[ORM\Column(type: Types::BLOB)]
    private mixed $data = null;

    public function __construct(?string $data = null)
    {
        $this->data = $data;
    }

    public function getData(): string
    {
        if (\is_resource($this->data)) {
            rewind($this->data);
            $this->data = (string) stream_get_contents($this->data);
        }

        return (string) $this->data;
    }

    public function setData(string $data): static
    {
        $this->data = $data;

        return $this;
    }
}
