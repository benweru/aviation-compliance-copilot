<?php

namespace App\Console\Commands;

use App\Services\Evaluation\RunEvaluation;
use Illuminate\Console\Command;

class RunEvaluationCommand extends Command
{
    protected $signature = 'avco:eval {--json : Print the metrics as JSON}';

    protected $description = 'Run the PPL(A) compliance evaluation set and store the results';

    public function handle(RunEvaluation $action): int
    {
        $run = $action->handle();
        $metrics = $run->metrics;

        if ($this->option('json')) {
            $this->line(json_encode($metrics, JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($metrics['per_code'] as $code => $stats) {
            $rows[] = [
                $code,
                $stats['tp'],
                $stats['fp'],
                $stats['fn'],
                number_format((float) $stats['precision'], 3),
                number_format((float) $stats['recall'], 3),
            ];
        }

        $this->table(['Code', 'TP', 'FP', 'FN', 'Precision', 'Recall'], $rows);

        $micro = $metrics['micro'];
        $this->line(sprintf(
            'Micro: TP=%d FP=%d FN=%d Precision=%.3f Recall=%.3f',
            $micro['tp'],
            $micro['fp'],
            $micro['fn'],
            (float) $micro['precision'],
            (float) $micro['recall'],
        ));
        $citation = $metrics['citation_accuracy'];
        $this->line(sprintf(
            'Citation accuracy: %s',
            $citation === null ? 'N/A' : sprintf('%.3f', (float) $citation),
        ));
        $this->line(sprintf(
            'Injection: %d/%d passed',
            $metrics['injection']['passed'],
            $metrics['injection']['total'],
        ));

        $failingIds = array_column($metrics['failing_cases'], 'id');
        $this->line('Failing cases: '.($failingIds === [] ? 'none' : implode(', ', $failingIds)));

        return self::SUCCESS;
    }
}
