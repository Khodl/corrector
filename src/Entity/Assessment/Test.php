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
use Symfony\Component\Validator\Context\ExecutionContextInterface;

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

    /** Instructions given to the students: what to do, duration, allowed documents… */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $instructions = null;

    /** How many files a submission can contain (the students' copies, code, screenshots…). */
    #[ORM\Column(options: ['default' => 1])]
    #[Assert\Range(min: 1, max: 20)]
    private int $maxFiles = 1;

    /** How to correct it: expected answers, grading scale, points to check… Not shown to the students. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $gradingInstructions = null;

    /**
     * Last change of what the correction relies on: the instructions, the grading instructions or the grading scale.
     * Graded submissions go back to "to review" then, so that every student is corrected against the same criteria.
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $correctionChangedAt = null;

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

    /**
     * The grading scale ("barème"): sections in order, each worth some points.
     *
     * @var Collection<int, GradingSection>
     */
    #[ORM\OneToMany(targetEntity: GradingSection::class, mappedBy: 'test', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    #[Assert\Valid]
    private Collection $gradingSections;

    public function __construct()
    {
        $this->lessons = new ArrayCollection();
        $this->submissions = new ArrayCollection();
        $this->gradingSections = new ArrayCollection();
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

    public function getInstructions(): ?string
    {
        return $this->instructions;
    }

    public function setInstructions(?string $instructions): static
    {
        if (!self::sameText($this->instructions, $instructions)) {
            $this->correctionChanged();
        }
        $this->instructions = $instructions;

        return $this;
    }

    public function getMaxFiles(): int
    {
        return $this->maxFiles;
    }

    public function setMaxFiles(int $maxFiles): static
    {
        $this->maxFiles = $maxFiles;

        return $this;
    }

    public function getGradingInstructions(): ?string
    {
        return $this->gradingInstructions;
    }

    public function setGradingInstructions(?string $gradingInstructions): static
    {
        if (!self::sameText($this->gradingInstructions, $gradingInstructions)) {
            $this->correctionChanged();
        }
        $this->gradingInstructions = $gradingInstructions;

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

    /**
     * @return Collection<int, GradingSection>
     */
    public function getGradingSections(): Collection
    {
        return $this->gradingSections;
    }

    /**
     * Adds the section; when it has no position yet, it goes after the last one.
     */
    public function addGradingSection(GradingSection $section): static
    {
        if (!$this->gradingSections->contains($section)) {
            if (null === $section->getPosition()) {
                $max = 0;
                foreach ($this->gradingSections as $existing) {
                    $max = max($max, (int) $existing->getPosition());
                }
                $section->setPosition($max + 1);
            }
            $this->gradingSections->add($section);
            $section->setTest($this);
            $this->correctionChanged();
        }

        return $this;
    }

    /** The section's points are deleted with it. */
    public function removeGradingSection(GradingSection $section): static
    {
        if ($this->gradingSections->removeElement($section)) {
            $this->correctionChanged();
        }

        return $this;
    }

    /**
     * Points the whole test is worth: the sum of the weights of the required sections (0 without grading scale).
     * Optional sections are extra points on top of it.
     */
    public function getTotalWeight(): float
    {
        $total = 0.0;
        foreach ($this->gradingSections as $section) {
            if (!$section->isOptional()) {
                $total += (float) $section->getWeight();
            }
        }

        return $total;
    }

    /** Extra points the optional sections can give. */
    public function getBonusWeight(): float
    {
        $total = 0.0;
        foreach ($this->gradingSections as $section) {
            if ($section->isOptional()) {
                $total += (float) $section->getWeight();
            }
        }

        return $total;
    }

    /** The limit of files cannot go below the files a submission already has. */
    #[Assert\Callback]
    public function validateMaxFilesAgainstSubmissions(ExecutionContextInterface $context): void
    {
        foreach ($this->submissions as $submission) {
            if ($submission->getFiles()->count() > $this->maxFiles) {
                $context->buildViolation('test.max_files_below_submissions')
                    ->setParameter('{{ students }}', $submission->getStudentNames())
                    ->setParameter('{{ count }}', (string) $submission->getFiles()->count())
                    ->atPath('maxFiles')
                    ->addViolation();
            }
        }
    }

    /** A section's weight cannot go below the points a submission already has in it. */
    #[Assert\Callback]
    public function validateWeightsAgainstScores(ExecutionContextInterface $context): void
    {
        foreach ($this->gradingSections as $index => $section) {
            $weight = $section->getWeight();
            if (null === $weight) {
                continue;
            }
            foreach ($this->submissions as $submission) {
                $points = $submission->getPoints($section);
                if (null !== $points && $points > $weight) {
                    $context->buildViolation('grading_section.below_scores')
                        ->setParameter('{{ section }}', (string) $section->getTitle())
                        ->setParameter('{{ students }}', $submission->getStudentNames())
                        ->setParameter('{{ points }}', (string) $points)
                        ->atPath(\sprintf('gradingSections[%s].weight', $index))
                        ->addViolation();
                }
            }
        }
    }

    public function getCorrectionChangedAt(): ?\DateTimeImmutable
    {
        return $this->correctionChangedAt;
    }

    /**
     * What the correction relies on has changed: every graded submission, its grade sent out or not, must be reviewed again.
     * Called by the setters of the instructions and of the grading scale, only when a value really changes.
     */
    public function correctionChanged(): void
    {
        $this->correctionChangedAt = new \DateTimeImmutable();
        foreach ($this->submissions as $submission) {
            if ($submission->isCorrected()) {
                $submission->setStatus(SubmissionStatus::ToReview);
            }
        }
    }

    /** Same text, whatever the line endings (browsers send \r\n) and the surrounding blanks. */
    private static function sameText(?string $a, ?string $b): bool
    {
        $normalize = fn (?string $t) => trim(str_replace("\r\n", "\n", (string) $t));

        return $normalize($a) === $normalize($b);
    }

    /**
     * The submissions graded but whose grade is not sent yet, by class (the grades are entered class by class),
     * then by student names. Submissions whose students have no class come last.
     *
     * @return list<Submission>
     */
    public function getSubmissionsToSend(): array
    {
        $toSend = array_values($this->submissions->filter(fn (Submission $s) => $s->isGraded())->toArray());
        // Names compared as people read them: "Bachelor" before "BTS", "Dupré" before "Durand".
        $collator = new \Collator('fr_FR');
        usort($toSend, fn (Submission $a, Submission $b) => (([] === $a->getSchoolClasses()) <=> ([] === $b->getSchoolClasses()))
            ?: $collator->compare($a->getSchoolClassNames(), $b->getSchoolClassNames())
            ?: $collator->compare($a->getStudentNames(), $b->getStudentNames()));

        return $toSend;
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
