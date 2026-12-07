<?php

namespace App\Entity\Assessment;

use App\Entity\Trait\UuidTrait;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * The points a submission got in one section of its test's grading scale.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['submission_id', 'section_id'])]
class SectionScore
{
    use UuidTrait;

    #[ORM\ManyToOne(inversedBy: 'scores')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Submission $submission = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?GradingSection $section = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 6, scale: 2)]
    #[Assert\NotNull]
    #[Assert\PositiveOrZero(message: 'section_score.negative')]
    private ?string $points = null;

    public function getSubmission(): ?Submission
    {
        return $this->submission;
    }

    public function setSubmission(?Submission $submission): static
    {
        $this->submission = $submission;

        return $this;
    }

    public function getSection(): ?GradingSection
    {
        return $this->section;
    }

    public function setSection(?GradingSection $section): static
    {
        $this->section = $section;

        return $this;
    }

    public function getPoints(): ?float
    {
        return null === $this->points ? null : (float) $this->points;
    }

    public function setPoints(?float $points): static
    {
        $this->points = null === $points ? null : (string) $points;

        return $this;
    }

    /** At most the section's weight, and only for a section of the submission's own test. */
    #[Assert\Callback]
    public function validateAgainstSection(ExecutionContextInterface $context): void
    {
        if (null === $this->section || null === $this->points) {
            return;
        }
        if (null !== $this->submission?->getTest() && $this->section->getTest() !== $this->submission->getTest()) {
            $context->buildViolation('section_score.other_test')
                ->setParameter('{{ section }}', (string) $this->section->getTitle())
                ->atPath('section')
                ->addViolation();
        }
        $weight = $this->section->getWeight();
        if (null !== $weight && $this->getPoints() > $weight) {
            $context->buildViolation('section_score.above_weight')
                ->setParameter('{{ section }}', (string) $this->section->getTitle())
                ->setParameter('{{ weight }}', (string) $weight)
                ->atPath('points')
                ->addViolation();
        }
    }
}
