<?php

namespace App\Http\Controllers;

use App\Models\EvalRun;
use App\Services\Evaluation\RunEvaluation;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class EvaluationController extends Controller
{
    public function index(): Response
    {
        $latest = EvalRun::query()->latest('id')->first();

        return Inertia::render('evaluation/index', [
            'latestRun' => $latest ? [
                'created_at' => $latest->created_at?->toIso8601String(),
                'mode' => $latest->mode,
                'cases' => $latest->cases,
                'micro' => $latest->metrics['micro'],
                'citation_accuracy' => $latest->metrics['citation_accuracy'],
                'injection' => $latest->metrics['injection'],
                'per_code' => $latest->metrics['per_code'],
                'failing_cases' => $latest->metrics['failing_cases'],
            ] : null,
        ]);
    }

    public function store(RunEvaluation $action): RedirectResponse
    {
        $action->handle();

        return to_route('evaluation.index')->with('status', 'Evaluation run completed.');
    }
}
