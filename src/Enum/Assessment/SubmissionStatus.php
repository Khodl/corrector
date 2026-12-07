<?php

namespace App\Enum\Assessment;

enum SubmissionStatus: string
{
    case ToGrade = 'to_grade';
    case Graded = 'graded';

    public function label(): string
    {
        return 'submission_status.'.$this->value;
    }
}
