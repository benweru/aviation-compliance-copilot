<?php

namespace App\Enums;

/** Only deterministic rule checks may raise "blocking"; AI findings are at most "major". */
enum FindingSeverity: string
{
    case Blocking = 'blocking';
    case Major = 'major';
    case Minor = 'minor';
    case Info = 'info';

    public function needsAttention(): bool
    {
        return in_array($this, [self::Blocking, self::Major], true);
    }
}
