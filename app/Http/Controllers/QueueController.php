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
            'sla' => $this->slaSummary(),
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

    /**
     * Open-file SLA health from real submission dates (whole days since submission).
     *
     * @return array{sla_days:int, open:int, within:int, approaching:int, overdue:int}
     */
    private function slaSummary(): array
    {
        $slaDays = (int) config('avco.sla_days');
        $warnFrom = (int) ceil($slaDays * 0.7);
        $summary = ['sla_days' => $slaDays, 'open' => 0, 'within' => 0, 'approaching' => 0, 'overdue' => 0];

        Application::query()
            ->whereIn('status', [ApplicationStatus::Submitted, ApplicationStatus::UnderReview, ApplicationStatus::InfoRequested])
            ->get(['id', 'submitted_at', 'decided_at'])
            ->each(function (Application $a) use (&$summary, $slaDays, $warnFrom) {
                $days = $a->daysWaiting();
                $summary['open']++;
                $bucket = $days > $slaDays ? 'overdue' : ($days >= $warnFrom ? 'approaching' : 'within');
                $summary[$bucket]++;
            });

        return $summary;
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
