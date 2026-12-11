<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\User;
use App\Services\Audit\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AuditController extends Controller
{
    public function index(Request $request, AuditLog $audit): Response
    {
        $validated = $request->validate([
            'reference' => ['nullable', 'string', 'max:255'],
            'action' => ['nullable', 'string', 'max:255'],
            'actor_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $reference = trim((string) ($validated['reference'] ?? ''));
        $action = trim((string) ($validated['action'] ?? ''));
        $actorId = $validated['actor_id'] ?? null;
        $from = $validated['from'] ?? null;
        $to = $validated['to'] ?? null;

        $mapEvent = fn (AuditEvent $event) => [
            'sequence' => $event->sequence,
            'occurred_at' => $event->occurred_at->copy()->timezone('Africa/Nairobi')->format('Y-m-d H:i'),
            'actor' => $event->actor?->name ?? '—',
            'action' => $event->action,
            'reference' => (string) ($event->payload['reference'] ?? ''),
            'hash' => substr($event->hash, 0, 8),
        ];

        $events = AuditEvent::query()
            ->with('actor')
            ->when(
                $reference !== '',
                fn ($query) => $query->whereRaw("payload->>'reference' = ?", [$reference]),
            )
            ->when($action !== '', fn ($query) => $query->where('action', $action))
            ->when($actorId !== null, fn ($query) => $query->where('actor_id', $actorId))
            ->when($from !== null, fn ($query) => $query->where('occurred_at', '>=', Carbon::parse($from, 'Africa/Nairobi')->startOfDay()->utc()))
            ->when($to !== null, fn ($query) => $query->where('occurred_at', '<=', Carbon::parse($to, 'Africa/Nairobi')->endOfDay()->utc()))
            ->orderByDesc('sequence')
            ->paginate(25)
            ->withQueryString()
            ->through($mapEvent);

        $actions = AuditEvent::query()
            ->distinct()
            ->orderBy('action')
            ->pluck('action')
            ->values()
            ->all();

        $actors = User::query()
            ->whereIn('id', AuditEvent::query()->whereNotNull('actor_id')->distinct()->select('actor_id'))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])
            ->values()
            ->all();

        $brokenSequence = $audit->verify();

        return Inertia::render('audit/index', [
            'events' => $events,
            'chain' => [
                'intact' => $brokenSequence === null,
                'broken_sequence' => $brokenSequence,
            ],
            'filters' => [
                'reference' => $reference,
                'action' => $action,
                'actor_id' => $actorId,
                'from' => $from,
                'to' => $to,
            ],
            'filterOptions' => [
                'actions' => $actions,
                'actors' => $actors,
            ],
        ]);
    }
}
