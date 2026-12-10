<?php

namespace App\Enums;

enum LicenceType: string
{
    case PplA = 'ppl_a';

    public function label(): string
    {
        return match ($this) {
            self::PplA => 'Private Pilot Licence (Aeroplane)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::PplA => 'PPL(A)',
        };
    }
}
