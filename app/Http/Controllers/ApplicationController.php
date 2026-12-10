<?php

namespace App\Http\Controllers;

use App\Http\Presenters\ApplicationPresenter;
use App\Http\Requests\StoreApplicationRequest;
use App\Jobs\RunComplianceCheck;
use App\Models\Application;
use App\Services\Workflow\ApplicationWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** The applicant's side: list, submit and follow your own applications. */
class ApplicationController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $applications = Application::query()
            ->with('inspector')
            // Applicants only ever query their own rows; inspectors see everything.
            ->when(! $user->isInspector(), fn ($q) => $q->where('applicant_id', $user->id))
            ->latest('submitted_at')
            ->paginate(10);

        return Inertia::render('applications/index', [
            'applications' => $applications->through(fn ($a) => ApplicationPresenter::row($a)),
            'canCreate' => $user->can('create', Application::class),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Application::class);

        return Inertia::render('applications/create');
    }

    public function store(StoreApplicationRequest $request, ApplicationWorkflow $workflow): RedirectResponse
    {
        $application = $workflow->submit($request->user(), $request->declared(), $request->documents());

        // Pre-check in the background (database queue). Inspectors can also re-run it.
        RunComplianceCheck::dispatch($application->id);

        return redirect()->route('applications.show', $application)
            ->with('success', "Application {$application->reference} submitted.");
    }

    public function show(Application $application): Response
    {
        Gate::authorize('view', $application);

        $application->load(['documents', 'statusChanges.actor']);

        return Inertia::render('applications/show', [
            'application' => ApplicationPresenter::summary($application),
            'documents' => $application->documents->map(fn ($d) => ApplicationPresenter::document($d)),
            'history' => $application->statusChanges->map(fn ($c) => ApplicationPresenter::history($c)),
        ]);
    }
}
