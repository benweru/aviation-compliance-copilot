<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Services\Audit\AuditLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditController extends Controller
{
    public function index(Request $request, AuditLog $audit): Response
    {
        $reference = trim((string) $request->query('reference', ''));

        $events = AuditEvent::query()
            ->with('actor')
            ->when(
                $reference !== '',
                fn ($query) => $query->whereRaw("payload->>'reference' = ?", [$reference]),
            )
            ->orderByDesc('sequence')
            ->limit(50)
            ->get()
            ->map(fn (AuditEvent $event) => [
                'sequence' => $event->sequence,
                'occurred_at' => $event->occurred_at->copy()->timezone('Africa/Nairobi')->format('Y-m-d H:i'),
                'actor' => $event->actor?->name ?? '—',
                'action' => $event->action,
                'reference' => (string) ($event->payload['reference'] ?? ''),
                'hash' => substr($event->hash, 0, 8),
            ])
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
            ],
        ]);
    }
}
