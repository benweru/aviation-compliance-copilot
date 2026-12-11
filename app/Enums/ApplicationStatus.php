<?php

namespace App\Enums;

/**
 * The licence application workflow. The allowed moves live in one table
 * (transitions()), so the rules are easy to read and to test.
 */
enum ApplicationStatus: string
{
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case InfoRequested = 'info_requested';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Submitted',
            self::UnderReview => 'Under review',
            self::InfoRequested => 'Info requested',
            self::Approved => 'Approved',
            self::Rejected => 'Rejected',
            self::Withdrawn => 'Withdrawn',
        };
    }

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Submitted => [self::UnderReview, self::Withdrawn],
            self::UnderReview => [self::Approved, self::Rejected, self::InfoRequested, self::Withdrawn],
            self::InfoRequested => [self::Submitted, self::Withdrawn],
            self::Withdrawn, self::Approved, self::Rejected => [],
        };
    }

    public function canWithdraw(): bool
    {
        return $this->canTransitionTo(self::Withdrawn);
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    public function isFinal(): bool
    {
        return $this->allowedTransitions() === [];
    }
}
