<?php

namespace App\Entity\Assessment;

use App\Entity\School\Student;
use App\Entity\Trait\TimestampableTrait;
use App\Entity\Trait\UuidTrait;
use App\Enum\Assessment\SubmissionStatus;
use App\Repository\Assessment\SubmissionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * What one student handed in for one test: at most one submission per student and test.
 */
#[ORM\Entity(repositoryClass: SubmissionRepository::class)]
#[ORM\UniqueConstraint(columns: ['test_id', 'student_id'])]
#[ORM\Index(columns: ['status'])]
#[UniqueEntity(fields: ['test', 'student'], message: 'submission.already_exists', errorPath: 'student')]
class Submission
{
    use UuidTrait;
    use TimestampableTrait;

    #[ORM\ManyToOne(inversedBy: 'submissions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?Test $test = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?Student $student = null;

    #[ORM\Column(length: 20, enumType: SubmissionStatus::class)]
    #[Assert\NotNull]
    private SubmissionStatus $status = SubmissionStatus::ToGrade;

    /** The student's answer as text; empty when it was handed in on paper or as a file. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $content = null;

    public function getTest(): ?Test
    {
        return $this->test;
    }

    public function setTest(?Test $test): static
    {
        $this->test = $test;

        return $this;
    }

    public function getStudent(): ?Student
    {
        return $this->student;
    }

    public function setStudent(?Student $student): static
    {
        $this->student = $student;

        return $this;
    }

    public function getStatus(): SubmissionStatus
    {
        return $this->status;
    }

    public function setStatus(SubmissionStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function isGraded(): bool
    {
        return SubmissionStatus::Graded === $this->status;
    }

    public function getContent(): ?string
    {
        return $this->content;
    }

    public function setContent(?string $content): static
    {
        $this->content = $content;

        return $this;
    }
}
