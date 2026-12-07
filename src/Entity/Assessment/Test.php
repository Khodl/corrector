<?php

namespace App\Entity\Assessment;

use App\Entity\Course\Lesson;
use App\Entity\Trait\TimestampableTrait;
use App\Entity\Trait\UuidTrait;
use App\Enum\Assessment\SubmissionStatus;
use App\Repository\Assessment\TestRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A test given to students. It covers zero, one or several lessons (possibly from different courses),
 * and each student hands in at most one submission for it, alone or in a group.
 */
#[ORM\Entity(repositoryClass: TestRepository::class)]
class Test
{
    use UuidTrait;
    use TimestampableTrait;

    #[ORM\Column(length: 200)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 200)]
    private ?string $title = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    /**
     * @var Collection<int, Lesson>
     */
    #[ORM\ManyToMany(targetEntity: Lesson::class, inversedBy: 'tests')]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $lessons;

    /**
     * @var Collection<int, Submission>
     */
    #[ORM\OneToMany(targetEntity: Submission::class, mappedBy: 'test', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'ASC'])]
    private Collection $submissions;

    public function __construct()
    {
        $this->lessons = new ArrayCollection();
        $this->submissions = new ArrayCollection();
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    /**
     * @return Collection<int, Lesson>
     */
    public function getLessons(): Collection
    {
        return $this->lessons;
    }

    public function addLesson(Lesson $lesson): static
    {
        if (!$this->lessons->contains($lesson)) {
            $this->lessons->add($lesson);
            $lesson->addTest($this);
        }

        return $this;
    }

    public function removeLesson(Lesson $lesson): static
    {
        if ($this->lessons->removeElement($lesson)) {
            $lesson->removeTest($this);
        }

        return $this;
    }

    /**
     * @return Collection<int, Submission>
     */
    public function getSubmissions(): Collection
    {
        return $this->submissions;
    }

    public function addSubmission(Submission $submission): static
    {
        if (!$this->submissions->contains($submission)) {
            $this->submissions->add($submission);
            $submission->setTest($this);
        }

        return $this;
    }

    public function removeSubmission(Submission $submission): static
    {
        $this->submissions->removeElement($submission);

        return $this;
    }

    public function countSubmissions(?SubmissionStatus $status = null): int
    {
        if (null === $status) {
            return $this->submissions->count();
        }

        return $this->submissions->filter(fn (Submission $s) => $s->getStatus() === $status)->count();
    }

    public function __toString(): string
    {
        return (string) $this->title;
    }
}
