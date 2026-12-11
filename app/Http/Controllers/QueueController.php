<?php

namespace App\Http\Controllers;

use App\Enums\ApplicationStatus;
use App\Http\Presenters\ApplicationPresenter;
use App\Models\Application;
use App\Services\Workflow\ApplicationWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** The inspector's review queue. */
class QueueController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Application::class);

        $status = ApplicationStatus::tryFrom((string) $request->query('status'));
        $search = trim((string) $request->query('search'));

        $applications = Application::query()
            ->with('inspector')
            ->withCount(['findings as flags_count' => fn ($q) => $q
                ->whereColumn('findings.check_run_id', 'applications.last_check_run_id')
                ->whereIn('severity', ApplicationPresenter::flagSeverities())])
            ->forStatus($status)
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('reference', 'ilike', "%{$search}%")
                ->orWhereRaw("declared->>'full_name' ilike ?", ["%{$search}%"])))
            ->orderBy('submitted_at')
            ->paginate(10)
            ->withQueryString();

        $counts = Application::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $statusCounts = collect(ApplicationStatus::cases())->mapWithKeys(fn ($s) => [$s->value => (int) ($counts[$s->value] ?? 0)]);
        $activeTotal = $statusCounts->except(ApplicationStatus::Withdrawn->value)->sum();

        return Inertia::render('queue/index', [
            'applications' => $applications->through(fn ($a) => ApplicationPresenter::row($a)),
            'counts' => [
                'all' => $activeTotal,
                ...$statusCounts->all(),
            ],
            'waiting' => Application::query()
                ->where('status', ApplicationStatus::Submitted)
                ->whereNull('inspector_id')
                ->count(),
            'filters' => ['status' => $status?->value, 'search' => $search],
        ]);
    }

    public function claimNext(Request $request, ApplicationWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('viewAny', Application::class);

        $application = $workflow->claimNext($request->user());

        return $application
            ? redirect()->route('review.show', $application)->with('success', "You claimed {$application->reference}.")
            : back()->with('error', 'The queue is empty. Nothing is waiting to be claimed.');
    }
}
