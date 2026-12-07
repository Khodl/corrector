<?php

namespace App\Enum\Ai;

enum QuestionStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Succeeded = 'succeeded';
    /** The provider declined to answer (safety refusal): no point retrying as is. */
    case Refused = 'refused';
    case Failed = 'failed';

    public function label(): string
    {
        return 'ai_question.status.'.$this->value;
    }

    public function isFinished(): bool
    {
        return \in_array($this, [self::Succeeded, self::Refused, self::Failed], true);
    }
}
