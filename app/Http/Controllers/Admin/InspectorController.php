<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin-only management of inspector accounts. Inspectors cannot self-register:
 * public sign-up and OAuth always create applicants, so this is the only way in.
 */
class InspectorController extends Controller
{
    use PasswordValidationRules, ProfileValidationRules;

    public function index(): Response
    {
        $inspectors = User::query()
            ->where('role', Role::Inspector)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'created_at' => $user->created_at?->copy()->timezone('Africa/Nairobi')->format('Y-m-d H:i'),
            ])
            ->values();

        return Inertia::render('admin/inspectors', [
            'inspectors' => $inspectors,
        ]);
    }

    public function store(Request $request, AuditLog $audit): RedirectResponse
    {
        $validated = $request->validate([
            'name' => $this->nameRules(),
            'email' => $this->emailRules(null),
            'password' => $this->passwordRules(),
        ]);

        $inspector = DB::transaction(function () use ($validated, $request, $audit): User {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'role' => Role::Inspector,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            $audit->record('inspector.created', $request->user(), $user, [
                'inspector_id' => $user->id,
                'email' => $user->email,
                'created_by' => $request->user()->id,
            ]);

            return $user;
        });

        return to_route('admin.inspectors.index')
            ->with('success', "Inspector account created for {$inspector->email}.");
    }
}
