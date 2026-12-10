<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Application;
use App\Models\User;

/**
 * Who may do what with an application. Every controller action calls one of these.
 * Applicants only ever see their own applications and can never change a status.
 */
class ApplicationPolicy
{
    /** The review queue. */
    public function viewAny(User $user): bool
    {
        return $user->isInspector();
    }

    public function view(User $user, Application $application): bool
    {
        return $user->isInspector() || $application->applicant_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->isApplicant();
    }

    public function claim(User $user, Application $application): bool
    {
        return $user->isInspector();
    }

    /** Only the inspector who claimed it (or an admin) records the decision. */
    public function decide(User $user, Application $application): bool
    {
        if (! $user->isInspector()) {
            return false;
        }

        return $application->inspector_id === $user->id || $user->role === Role::Admin;
    }

    public function runCheck(User $user, Application $application): bool
    {
        return $user->isInspector();
    }
}
