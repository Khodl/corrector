<?php

namespace App\Enum\Assessment;

enum SubmissionStatus: string
{
    case ToGrade = 'to_grade';
    case Graded = 'graded';
    /** Graded, and the grade (with the feedback) has been sent out to the student or the school. */
    case Submitted = 'submitted';
    /** Graded before the last change of the test's instructions or grading scale: to correct again. */
    case ToReview = 'to_review';

    /** It has a finished correction: graded, whether the grade was sent out or not. */
    public function isCorrected(): bool
    {
        return self::Graded === $this || self::Submitted === $this;
    }

    /** Color of its meaning in the UI (see the tone-* classes of assets/styles/app.css). */
    public function tone(): string
    {
        return match ($this) {
            self::ToGrade => 'neutral',
            self::Graded => 'info',
            self::Submitted => 'success',
            self::ToReview => 'warning',
        };
    }

    public function label(): string
    {
        return 'submission_status.'.$this->value;
    }
}
