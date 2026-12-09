<?php

namespace App\Enum\Assessment;

enum SubmissionStatus: string
{
    case ToGrade = 'to_grade';
    case Graded = 'graded';
    /** Graded before the last change of the test's instructions or grading scale: to correct again. */
    case ToReview = 'to_review';

    public function label(): string
    {
        return 'submission_status.'.$this->value;
    }
}
