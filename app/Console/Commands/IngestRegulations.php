<?php

namespace App\Console\Commands;

use App\Models\Clause;
use App\Services\LlmGateway;
use App\Services\Regulations\RegulationParser;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Pgvector\Laravel\Vector;

#[Signature('avco:ingest-regulations {--fresh : Delete existing clauses first} {--no-embed : Skip embeddings (full-text search only)}')]
#[Description('Parse the KCAA Personnel Licensing Regulations PDF into citable clauses')]
class IngestRegulations extends Command
{
    public function handle(RegulationParser $parser, LlmGateway $gateway): int
    {
        $source = config('avco.regulations.source');

        if ($this->option('fresh')) {
            Clause::where('source', $source)->delete();
        }

        $clauses = $parser->parse(config('avco.regulations.pdf'));

        foreach ($clauses as $clause) {
            Clause::updateOrCreate(
                ['source' => $source, 'clause_ref' => $clause['clause_ref']],
                $clause,
            );
        }

        $regulationCount = count(array_unique(array_column($clauses, 'regulation_number')));
        $this->info("Ingested {$regulationCount} regulations as ".count($clauses).' clauses.');

        if ($this->option('no-embed') || ! $gateway->isOnline()) {
            $this->warn('Embeddings skipped: AI offline, full-text search only.');

            return self::SUCCESS;
        }

        $this->embedMissing($gateway);

        return self::SUCCESS;
    }

    private function embedMissing(LlmGateway $gateway): void
    {
        $missing = Clause::whereNull('embedding')->get();
        if ($missing->isEmpty()) {
            $this->info('All clauses already have embeddings.');

            return;
        }

        $bar = $this->output->createProgressBar($missing->count());
        foreach ($missing->chunk(50) as $chunk) {
            $texts = $chunk->map(fn (Clause $c) => "{$c->clause_ref} {$c->heading}\n{$c->text}")->values()->all();
            $vectors = $gateway->embed($texts);

            // Free API tiers rate-limit per minute, so wait and retry a few times.
            for ($attempt = 1; $vectors === null && $attempt <= 6; $attempt++) {
                sleep(20);
                $vectors = $gateway->embed($texts);
            }

            if ($vectors === null) {
                $this->newLine();
                $this->warn('Embedding call failed; remaining clauses stay full-text only.');

                return;
            }

            foreach ($chunk->values() as $i => $clause) {
                $clause->update(['embedding' => new Vector($vectors[$i])]);
            }
            $bar->advance($chunk->count());
        }
        $bar->finish();
        $this->newLine();
        $this->info('Embeddings stored.');
    }
}
