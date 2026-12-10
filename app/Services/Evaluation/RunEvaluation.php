<?php

namespace App\Services\Evaluation;

use App\Models\EvalRun;

class RunEvaluation
{
    public function __construct(
        private EvaluationRunner $runner,
        private EvaluationScorer $scorer,
    ) {}

    public function handle(): EvalRun
    {
        $run = $this->runner->run();
        $metrics = $this->scorer->score($run['results']);

        return EvalRun::create([
            'mode' => $run['mode'],
            'cases' => $metrics['cases'],
            'metrics' => $metrics,
            'per_case' => $run['results'],
        ]);
    }
}
