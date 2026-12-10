<?php

namespace App\Exceptions;

use App\Enums\ApplicationStatus;
use RuntimeException;

class InvalidTransition extends RuntimeException
{
    public static function between(ApplicationStatus $from, ApplicationStatus $to): self
    {
        return new self("An application cannot move from \"{$from->label()}\" to \"{$to->label()}\".");
    }
}
