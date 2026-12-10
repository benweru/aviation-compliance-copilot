<?php

namespace App\Http\Controllers;

use App\Exceptions\InvalidTransition;
use App\Http\Presenters\ApplicationPresenter;
use App\Http\Presenters\ReviewPresenter;
use App\Http\Requests\DecisionRequest;
use App\Jobs\RunComplianceCheck;
use App\Models\Application;
use App\Services\LlmGateway;
use App\Services\Workflow\ApplicationWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** The inspector's review workspace for one application. */
class ReviewController extends Controller
{
    public function show(Request $request, Application $application, LlmGateway $gateway): Response
    {
        Gate::authorize('viewAny', Application::class);
        Gate::authorize('view', $application);

        $application->load(['documents', 'inspector', 'statusChanges.actor']);
        // Not eager-loaded: the relation needs this application's last_check_run_id.
        $findings = $application->latestFindings()->with('clause')->get();
        $user = $request->user();

        return Inertia::render('review/show', [
            'application' => ApplicationPresenter::summary($application),
            'documents' => $application->documents->map(fn ($d) => ApplicationPresenter::document($d)),
            'findings' => $findings
                ->sortBy(fn ($f) => array_search($f->severity->value, ['blocking', 'major', 'minor', 'info']))
                ->values()
                ->map(fn ($f) => ApplicationPresenter::finding($f)),
            'fields' => ReviewPresenter::fields($application),
            'logbook' => ReviewPresenter::logbook($application),
            'history' => $application->statusChanges->map(fn ($c) => ApplicationPresenter::history($c)),
            'check' => [
                'ai_mode' => $application->ai_mode,
                'checked_at' => $application->checked_at?->toIso8601String(),
                'mode_label' => $application->ai_mode === 'live'
                    ? 'AI live ('.ucfirst($gateway->provider()).')'
                    : 'AI offline, rule checks only',
            ],
            'can' => [
                'claim' => $user->can('claim', $application) && $application->status->value === 'submitted',
                'decide' => $user->can('decide', $application) && $application->status->value === 'under_review',
                'runCheck' => $user->can('runCheck', $application),
            ],
        ]);
    }

    public function claim(Request $request, Application $application, ApplicationWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('claim', $application);

        try {
            $workflow->claim($application, $request->user());
        } catch (InvalidTransition $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "You claimed {$application->reference}.");
    }

    public function decide(DecisionRequest $request, Application $application, ApplicationWorkflow $workflow): RedirectResponse
    {
        try {
            $workflow->decide($application, $request->user(), $request->decision(), $request->validated('reason'));
        } catch (InvalidTransition $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('queue.index')
            ->with('success', "{$application->reference}: {$application->status->label()}.");
    }

    public function check(Application $application): RedirectResponse
    {
        Gate::authorize('runCheck', $application);

        // Run now (not queued) so the inspector sees the result straight away.
        RunComplianceCheck::dispatchSync($application->id);

        return back()->with('success', 'Compliance check finished.');
    }
}
