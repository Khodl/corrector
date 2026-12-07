<?php

namespace App\Entity\Assessment;

use App\Entity\Trait\TimestampableTrait;
use App\Entity\Trait\UuidTrait;
use App\Repository\Assessment\GradingSectionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One section of a test's grading scale ("barème"), e.g. "Syntaxe — 6 points".
 * Its weight is the number of points it is worth; each submission gets 0 to that many points in it.
 */
#[ORM\Entity(repositoryClass: GradingSectionRepository::class)]
class GradingSection
{
    use UuidTrait;
    use TimestampableTrait;

    #[ORM\ManyToOne(inversedBy: 'gradingSections')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?Test $test = null;

    #[ORM\Column(length: 200)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 200)]
    private ?string $title = null;

    /** Points the section is worth (decimal: 2.5 is allowed). */
    #[ORM\Column(type: Types::DECIMAL, precision: 6, scale: 2)]
    #[Assert\NotNull]
    #[Assert\Positive]
    #[Assert\LessThan(10000)]
    private ?string $weight = null;

    #[ORM\Column]
    #[Assert\Positive]
    private ?int $position = null;

    public function getTest(): ?Test
    {
        return $this->test;
    }

    public function setTest(?Test $test): static
    {
        $this->test = $test;

        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getWeight(): ?float
    {
        return null === $this->weight ? null : (float) $this->weight;
    }

    public function setWeight(?float $weight): static
    {
        $this->weight = null === $weight ? null : (string) $weight;

        return $this;
    }

    public function getPosition(): ?int
    {
        return $this->position;
    }

    public function setPosition(?int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function __toString(): string
    {
        return (string) $this->title;
    }
}
