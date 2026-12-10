<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Clause;
use App\Services\Regulations\ClauseSearch;
use Illuminate\Http\Request;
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
        $present = fn (Clause $c) => [
            'id' => $c->id,
            'clause_ref' => $c->clause_ref,
            'heading' => $c->heading,
            'subheading' => $c->subheading,
            'part' => $c->part,
            'text' => $c->text,
            'page' => $c->page,
        ];

        if ($query !== '') {
            $results = $search->search($query, 20)->map($present);
            $clauses = ['data' => $results, 'total' => $results->count(), 'prev_page_url' => null, 'next_page_url' => null];
        } else {
            $clauses = Clause::orderBy('regulation_number')->orderBy('id')->paginate(25)->withQueryString()->through($present);
        }

        return Inertia::render('regulations/index', [
            'clauses' => $clauses,
            'query' => $query,
            'totalClauses' => Clause::count(),
            'embeddedClauses' => Clause::whereNotNull('embedding')->count(),
        ]);
    }
}
