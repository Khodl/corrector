<?php

namespace App\Assessment;

use App\Entity\Assessment\Submission;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Attribute\AsTwigFunction;

/**
 * Turns points into the final grade, on the scale set in .env (GRADE_MIN to GRADE_MAX, 1 to 6 by default):
 * grade = points / total × (max − min) + min, rounded to the nearest GRADE_ROUNDING (0.25 by default: quarter points).
 * No points gives the minimum, all the points the maximum. Extra points (optional sections) can push the points
 * above the total: they make up for points lost elsewhere, but the grade never goes above the maximum.
 */
final class GradeScale
{
    public function __construct(
        #[Autowire('%env(float:GRADE_MIN)%')]
        private readonly float $min,
        #[Autowire('%env(float:GRADE_MAX)%')]
        private readonly float $max,
        #[Autowire('%env(float:GRADE_ROUNDING)%')]
        private readonly float $rounding = 0.0,
    ) {
        if ($this->min >= $this->max) {
            throw new \InvalidArgumentException(\sprintf('GRADE_MIN (%s) must be lower than GRADE_MAX (%s).', $this->min, $this->max));
        }
        if ($this->rounding < 0 || $this->rounding > $this->max - $this->min) {
            throw new \InvalidArgumentException(\sprintf('GRADE_ROUNDING (%s) must be between 0 (no rounding) and the size of the scale.', $this->rounding));
        }
    }

    public function getMin(): float
    {
        return $this->min;
    }

    public function getMax(): float
    {
        return $this->max;
    }

    /**
     * @param float $points obtained, extra points included (they may exceed the total)
     *
     * @throws \InvalidArgumentException when the total is not positive or the points are negative
     */
    public function grade(float $points, float $total): float
    {
        if ($total <= 0) {
            throw new \InvalidArgumentException('The total of points must be positive.');
        }
        if ($points < 0) {
            throw new \InvalidArgumentException(\sprintf('%s points cannot be negative.', $points));
        }

        return $this->round(min($this->max, $points / $total * ($this->max - $this->min) + $this->min));
    }

    /** To the nearest step (half up: 4.625 → 4.75), kept within min and max. */
    public function round(float $grade): float
    {
        if (0.0 === $this->rounding) {
            return $grade;
        }
        // The small epsilon absorbs float errors such as 4.6249999… for 4.625.
        $rounded = floor($grade / $this->rounding + 0.5 + 1e-9) * $this->rounding;

        return round(max($this->min, min($this->max, $rounded)), 10);
    }

    /**
     * The submission's grade, or null until every required section of its test's grading scale has its points.
     */
    #[AsTwigFunction('grade')]
    public function gradeOf(Submission $submission): ?float
    {
        $test = $submission->getTest();
        if (null === $test || !$submission->isFullyScored() || $test->getTotalWeight() <= 0) {
            return null;
        }

        return $this->grade((float) $submission->getTotalPoints(), $test->getTotalWeight());
    }

    /** @return array{min: float, max: float, rounding: float} */
    #[AsTwigFunction('grade_scale')]
    public function toArray(): array
    {
        return ['min' => $this->min, 'max' => $this->max, 'rounding' => $this->rounding];
    }
}
