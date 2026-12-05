<?php

namespace App\Enum\School;

enum Language: string
{
    case FR = 'fr';
    case EN = 'en';

    public function label(): string
    {
        return 'language.'.$this->value;
    }
}
