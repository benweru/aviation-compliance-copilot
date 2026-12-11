<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Clause;
use App\Services\Regulations\ClauseSearch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Browse and search the ingested regulation clauses. */
class RegulationController extends Controller
{
    public function index(Request $request, ClauseSearch $search): Response
    {
        Gate::authorize('viewAny', Application::class);

        $query = trim((string) $request->query('q'));
        $part = trim((string) $request->query('part', ''));
        $jump = trim((string) $request->query('jump', ''));

        $present = fn (Clause $c) => [
            'id' => $c->id,
            'clause_ref' => $c->clause_ref,
            'heading' => $c->heading,
            'subheading' => $c->subheading,
            'part' => $c->part,
            'text' => $c->text,
            'page' => $c->page,
        ];

        $parts = Clause::query()
            ->select('part', DB::raw('count(*) as clause_count'))
            ->whereNotNull('part')
            ->groupBy('part')
            ->get()
            ->sortBy('part', SORT_NATURAL)
            ->values()
            ->map(fn ($row) => ['part' => $row->part, 'count' => (int) $row->clause_count])
            ->all();

        if ($query !== '') {
            $results = $search->search($query, 20)->map($present);
            $clauses = ['data' => $results, 'total' => $results->count(), 'prev_page_url' => null, 'next_page_url' => null];
        } else {
            $browse = Clause::query()
                ->when($part !== '', fn ($q) => $q->where('part', $part))
                ->when($jump !== '', function ($q) use ($jump) {
                    $like = str_replace(['%', '_'], ['\\%', '\\_'], $jump).'%';
                    $q->where(function ($inner) use ($like) {
                        $inner->where('clause_ref', 'ilike', $like)
                            ->orWhereRaw('cast(regulation_number as text) like ?', [$like]);
                    });
                })
                ->orderBy('regulation_number')
                ->orderBy('id');

            $clauses = $browse->paginate(25)->withQueryString()->through($present);
        }

        return Inertia::render('regulations/index', [
            'clauses' => $clauses,
            'query' => $query,
            'part' => $part !== '' ? $part : null,
            'jump' => $jump !== '' ? $jump : null,
            'parts' => $parts,
            'totalClauses' => Clause::count(),
            'embeddedClauses' => Clause::whereNotNull('embedding')->count(),
        ]);
    }
}
