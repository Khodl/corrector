<?php

namespace App\Entity\Assessment;

use App\Entity\File\StoredFile;
use App\Entity\School\SchoolClass;
use App\Entity\School\Student;
use App\Entity\Trait\TimestampableTrait;
use App\Entity\Trait\UuidTrait;
use App\Enum\Assessment\SubmissionStatus;
use App\Enum\School\Language;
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

    /** When its correction was last finished ("graded" or "submitted"); compared with the test's correctionChangedAt. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $gradedAt = null;

    /** When the grade was last sent out; kept when the submission goes back to review, to know it must be sent again. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $submittedAt = null;

    /** The student's answer as text; empty when it was handed in on paper or as a file. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $content = null;

    /**
     * Files handed in (PDF, images, source code…), kept in the content-addressed file store.
     * Unlinking a file does not delete it: the same content may be used elsewhere.
     *
     * @var Collection<int, StoredFile>
     */
    #[ORM\ManyToMany(targetEntity: StoredFile::class)]
    #[ORM\OrderBy(['originalName' => 'ASC'])]
    private Collection $files;

    /** The teacher's context about this submission: handed in late, done at home, oral complement… */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    // The teacher's own review, never shown to the student.

    /** What was there and good. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $reviewGood = null;

    /** What was there but not good. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $reviewBad = null;

    /** What was missing. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $reviewMissing = null;

    /** What was there but not asked for. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $reviewExtra = null;

    // The feedback written for the student, read in order: intro, good, bad, missing, extra, outro.

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $feedbackIntro = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $feedbackGood = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $feedbackBad = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $feedbackMissing = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $feedbackExtra = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $feedbackOutro = null;

    /**
     * Points per section of the test's grading scale; a section without score is not graded yet.
     *
     * @var Collection<int, SectionScore>
     */
    #[ORM\OneToMany(targetEntity: SectionScore::class, mappedBy: 'submission', cascade: ['persist'], orphanRemoval: true)]
    #[Assert\Valid]
    private Collection $scores;

    public function __construct()
    {
        $this->students = new ArrayCollection();
        $this->files = new ArrayCollection();
        $this->scores = new ArrayCollection();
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
     * @return Collection<int, StoredFile>
     */
    public function getFiles(): Collection
    {
        return $this->files;
    }

    public function addFile(StoredFile $file): static
    {
        if (!$this->files->contains($file)) {
            $this->files->add($file);
        }

        return $this;
    }

    public function removeFile(StoredFile $file): static
    {
        $this->files->removeElement($file);

        return $this;
    }

    /** Files the submission can contain, as set on its test (1 without test). */
    public function getMaxFiles(): int
    {
        return $this->test?->getMaxFiles() ?? 1;
    }

    /** No more files than the test accepts. */
    #[Assert\Callback]
    public function validateFileCount(ExecutionContextInterface $context): void
    {
        if ($this->files->count() > $this->getMaxFiles()) {
            $context->buildViolation('submission.too_many_files')
                ->setParameter('{{ max }}', (string) $this->getMaxFiles())
                ->setParameter('{{ count }}', (string) $this->files->count())
                ->atPath('files')
                ->addViolation();
        }
    }

    public function findFile(string $id): ?StoredFile
    {
        foreach ($this->files as $file) {
            if ((string) $file->getId() === $id) {
                return $file;
            }
        }

        return null;
    }

    /**
     * @return Collection<int, SectionScore>
     */
    public function getScores(): Collection
    {
        return $this->scores;
    }

    public function getScore(GradingSection $section): ?SectionScore
    {
        foreach ($this->scores as $score) {
            if ($score->getSection() === $section) {
                return $score;
            }
        }

        return null;
    }

    public function getPoints(GradingSection $section): ?float
    {
        return $this->getScore($section)?->getPoints();
    }

    /**
     * Sets the points obtained in a section; null removes them (section not graded).
     */
    public function setPoints(GradingSection $section, ?float $points): static
    {
        $score = $this->getScore($section);
        if (null === $points) {
            if (null !== $score) {
                $this->scores->removeElement($score);
            }

            return $this;
        }
        if (null === $score) {
            $score = (new SectionScore())->setSection($section)->setSubmission($this);
            $this->scores->add($score);
        }
        $score->setPoints($points);

        return $this;
    }

    /** Sum of the points obtained, extra points of optional sections included; null while no section is scored. */
    public function getTotalPoints(): ?float
    {
        if ($this->scores->isEmpty()) {
            return null;
        }
        $total = 0.0;
        foreach ($this->scores as $score) {
            $total += (float) $score->getPoints();
        }

        return $total;
    }

    /** Every required section of the test's grading scale has its points (optional ones may stay empty). */
    public function isFullyScored(): bool
    {
        if (null === $this->test || $this->test->getTotalWeight() <= 0) {
            return false;
        }
        foreach ($this->test->getGradingSections() as $section) {
            if (!$section->isOptional() && null === $this->getScore($section)) {
                return false;
            }
        }

        return true;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;

        return $this;
    }

    public function getReviewGood(): ?string
    {
        return $this->reviewGood;
    }

    public function setReviewGood(?string $reviewGood): static
    {
        $this->reviewGood = $reviewGood;

        return $this;
    }

    public function getReviewBad(): ?string
    {
        return $this->reviewBad;
    }

    public function setReviewBad(?string $reviewBad): static
    {
        $this->reviewBad = $reviewBad;

        return $this;
    }

    public function getReviewMissing(): ?string
    {
        return $this->reviewMissing;
    }

    public function setReviewMissing(?string $reviewMissing): static
    {
        $this->reviewMissing = $reviewMissing;

        return $this;
    }

    public function getReviewExtra(): ?string
    {
        return $this->reviewExtra;
    }

    public function setReviewExtra(?string $reviewExtra): static
    {
        $this->reviewExtra = $reviewExtra;

        return $this;
    }

    public function getFeedbackIntro(): ?string
    {
        return $this->feedbackIntro;
    }

    public function setFeedbackIntro(?string $feedbackIntro): static
    {
        $this->feedbackIntro = $feedbackIntro;

        return $this;
    }

    public function getFeedbackGood(): ?string
    {
        return $this->feedbackGood;
    }

    public function setFeedbackGood(?string $feedbackGood): static
    {
        $this->feedbackGood = $feedbackGood;

        return $this;
    }

    public function getFeedbackBad(): ?string
    {
        return $this->feedbackBad;
    }

    public function setFeedbackBad(?string $feedbackBad): static
    {
        $this->feedbackBad = $feedbackBad;

        return $this;
    }

    public function getFeedbackMissing(): ?string
    {
        return $this->feedbackMissing;
    }

    public function setFeedbackMissing(?string $feedbackMissing): static
    {
        $this->feedbackMissing = $feedbackMissing;

        return $this;
    }

    public function getFeedbackExtra(): ?string
    {
        return $this->feedbackExtra;
    }

    public function setFeedbackExtra(?string $feedbackExtra): static
    {
        $this->feedbackExtra = $feedbackExtra;

        return $this;
    }

    public function getFeedbackOutro(): ?string
    {
        return $this->feedbackOutro;
    }

    public function setFeedbackOutro(?string $feedbackOutro): static
    {
        $this->feedbackOutro = $feedbackOutro;

        return $this;
    }

    /** The parts of the feedback, in reading order. */
    public const FEEDBACK_PARTS = ['intro', 'good', 'bad', 'missing', 'extra', 'outro'];

    /**
     * The feedback as the student reads it: intro, good, bad, missing, extra, outro, one paragraph each
     * (empty parts left out, line endings normalized). A part with a title (keyed by part name, e.g. "good")
     * gets it on its own line above its text.
     *
     * @param array<string, string> $titles
     */
    public function getFeedbackText(array $titles = []): string
    {
        $parts = array_combine(self::FEEDBACK_PARTS, [$this->feedbackIntro, $this->feedbackGood, $this->feedbackBad, $this->feedbackMissing, $this->feedbackExtra, $this->feedbackOutro]);
        $paragraphs = [];
        foreach ($parts as $name => $text) {
            $text = trim(str_replace("\r\n", "\n", (string) $text));
            if ('' === $text) {
                continue;
            }
            $title = trim($titles[$name] ?? '');
            $paragraphs[] = '' === $title ? $text : $title."\n".$text;
        }

        return implode("\n\n", $paragraphs);
    }

    /**
     * The students' classes for this test: those that follow a course of the test, or else all the students'
     * classes (a student can be in several), by name.
     *
     * @return list<SchoolClass>
     */
    public function getSchoolClasses(): array
    {
        $courses = [];
        foreach ($this->test?->getLessons() ?? [] as $lesson) {
            if (null !== $course = $lesson->getCourse()) {
                $courses[] = $course;
            }
        }

        $classes = [];
        foreach ($this->students as $student) {
            foreach ($student->getSchoolClasses() as $class) {
                $classes[spl_object_id($class)] = $class;
            }
        }
        $following = array_filter($classes, function (SchoolClass $class) use ($courses): bool {
            foreach ($courses as $course) {
                if ($class->getCourses()->contains($course)) {
                    return true;
                }
            }

            return false;
        });

        $classes = array_values([] !== $following ? $following : $classes);
        $collator = new \Collator('fr_FR');
        usort($classes, fn (SchoolClass $a, SchoolClass $b) => $collator->compare((string) $a->getName(), (string) $b->getName()));

        return $classes;
    }

    /** "BTS SIO 1re année, Option facultative": the names of the students' classes for this test. */
    public function getSchoolClassNames(): string
    {
        return implode(', ', array_map(fn (SchoolClass $c) => $c->getName(), $this->getSchoolClasses()));
    }

    /**
     * The language of the students' classes for this test. Null when there is none, or when they don't agree
     * on one language.
     */
    public function getClassLanguage(): ?Language
    {
        $languages = array_unique(array_map(fn (SchoolClass $c) => $c->getLanguage()?->value, $this->getSchoolClasses()));
        $languages = array_values(array_filter($languages));

        return 1 === \count($languages) ? Language::from($languages[0]) : null;
    }

    public function hasReview(): bool
    {
        return null !== ($this->reviewGood ?? $this->reviewBad ?? $this->reviewMissing ?? $this->reviewExtra);
    }

    public function hasFeedback(): bool
    {
        return null !== ($this->feedbackIntro ?? $this->feedbackGood ?? $this->feedbackBad ?? $this->feedbackMissing ?? $this->feedbackExtra ?? $this->feedbackOutro);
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
        // Saving it again with the same status (a form does) keeps the dates; going from graded to submitted keeps gradedAt.
        if ($status->isCorrected() && !$this->status->isCorrected()) {
            $this->gradedAt = new \DateTimeImmutable();
        }
        if (SubmissionStatus::Submitted === $status && SubmissionStatus::Submitted !== $this->status) {
            $this->submittedAt = new \DateTimeImmutable();
        }
        $this->status = $status;

        return $this;
    }

    public function isGraded(): bool
    {
        return SubmissionStatus::Graded === $this->status;
    }

    public function getGradedAt(): ?\DateTimeImmutable
    {
        return $this->gradedAt;
    }

    public function getSubmittedAt(): ?\DateTimeImmutable
    {
        return $this->submittedAt;
    }

    public function isSubmitted(): bool
    {
        return SubmissionStatus::Submitted === $this->status;
    }

    /** Graded, whether the grade was sent out or not. */
    public function isCorrected(): bool
    {
        return $this->status->isCorrected();
    }

    public function isToReview(): bool
    {
        return SubmissionStatus::ToReview === $this->status;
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
