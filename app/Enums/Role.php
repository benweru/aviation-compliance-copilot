<?php

namespace App\Enums;

enum Role: string
{
    case Applicant = 'applicant';
    case Inspector = 'inspector';
    case Admin = 'admin';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
