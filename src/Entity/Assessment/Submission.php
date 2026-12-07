<?php

namespace App\Entity\Assessment;

use App\Entity\School\Student;
use App\Entity\Trait\TimestampableTrait;
use App\Entity\Trait\UuidTrait;
use App\Enum\Assessment\SubmissionStatus;
use App\Repository\Assessment\SubmissionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * What a student, or a group of students, handed in for one test.
 * Each student has at most one submission per test, alone or in a group (checked on validation).
 */
#[ORM\Entity(repositoryClass: SubmissionRepository::class)]
#[ORM\Index(columns: ['status'])]
class Submission
{
    use UuidTrait;
    use TimestampableTrait;

    #[ORM\ManyToOne(inversedBy: 'submissions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?Test $test = null;

    /**
     * The student who handed it in, or the members of the group: at least one.
     *
     * @var Collection<int, Student>
     */
    #[ORM\ManyToMany(targetEntity: Student::class)]
    #[ORM\OrderBy(['lastName' => 'ASC', 'firstName' => 'ASC'])]
    #[Assert\Count(min: 1, minMessage: 'submission.students_required')]
    private Collection $students;

    #[ORM\Column(length: 20, enumType: SubmissionStatus::class)]
    #[Assert\NotNull]
    private SubmissionStatus $status = SubmissionStatus::ToGrade;

    /** The student's answer as text; empty when it was handed in on paper or as a file. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $content = null;

    public function __construct()
    {
        $this->students = new ArrayCollection();
    }

    public function getTest(): ?Test
    {
        return $this->test;
    }

    public function setTest(?Test $test): static
    {
        $this->test = $test;

        return $this;
    }

    /**
     * @return Collection<int, Student>
     */
    public function getStudents(): Collection
    {
        return $this->students;
    }

    public function addStudent(Student $student): static
    {
        if (!$this->students->contains($student)) {
            $this->students->add($student);
        }

        return $this;
    }

    public function removeStudent(Student $student): static
    {
        $this->students->removeElement($student);

        return $this;
    }

    public function isGroup(): bool
    {
        return $this->students->count() > 1;
    }

    /** "Dupré Élodie, Smith Anna", in alphabetical order. */
    public function getStudentNames(): string
    {
        $names = $this->students->map(fn (Student $s) => $s->getLastName().' '.$s->getFirstName())->toArray();
        sort($names);

        return implode(', ', $names);
    }

    /**
     * A student hands in at most one submission per test, alone or in a group.
     */
    #[Assert\Callback]
    public function validateOneSubmissionPerStudent(ExecutionContextInterface $context): void
    {
        if (null === $this->test) {
            return;
        }

        $taken = [];
        foreach ($this->test->getSubmissions() as $other) {
            if ($other === $this) {
                continue;
            }
            foreach ($other->getStudents() as $student) {
                if ($this->students->contains($student)) {
                    $taken[] = $student->getLastName().' '.$student->getFirstName();
                }
            }
        }

        if ([] !== $taken) {
            $context->buildViolation('submission.already_exists')
                ->setParameter('{{ students }}', implode(', ', array_unique($taken)))
                ->atPath('students')
                ->addViolation();
        }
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
