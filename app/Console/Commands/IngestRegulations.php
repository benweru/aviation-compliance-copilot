<?php

namespace App\Console\Commands;

use App\Models\Clause;
use App\Services\LlmGateway;
use App\Services\Regulations\RegulationParser;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Sleep;
use Laravel\Ai\Exceptions\RateLimitedException;
use Pgvector\Laravel\Vector;
use Throwable;

#[Signature('avco:ingest-regulations {--fresh : Delete existing clauses first} {--no-embed : Skip embeddings (full-text search only)} {--embed-only : Skip PDF parsing; embed only clauses missing embeddings} {--max-pauses=12 : Give up after this many quota pauses in a row (each waits up to 5 minutes)}')]
#[Description('Parse the KCAA Personnel Licensing Regulations PDF into citable clauses')]
class IngestRegulations extends Command
{
    private const int EMBED_BATCH_SIZE = 20;

    private const int EMBED_MAX_ATTEMPTS = 8;

    private const int EMBED_PAUSE_SECONDS = 300;

    public function handle(RegulationParser $parser, LlmGateway $gateway): int
    {
        if ($this->option('embed-only')) {
            if ($this->option('no-embed') || ! $gateway->isOnline()) {
                $this->warn('Embeddings skipped: AI offline, full-text search only.');

                return self::SUCCESS;
            }

            $this->embedMissing($gateway);

            return self::SUCCESS;
        }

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
        $total = Clause::count();
        $missingCount = Clause::whereNull('embedding')->count();

        if ($missingCount === 0) {
            $this->info('All clauses already have embeddings.');
            $this->info("Embeddings stored: {$total}/{$total} clauses embedded.");

            return;
        }

        $this->info("Embedding {$missingCount} clauses missing embeddings.");

        $maxPauses = max(0, (int) $this->option('max-pauses'));
        $pauses = 0;

        while (true) {
            $chunk = Clause::query()
                ->whereNull('embedding')
                ->orderBy('id')
                ->limit(self::EMBED_BATCH_SIZE)
                ->get();

            if ($chunk->isEmpty()) {
                break;
            }

            $texts = $chunk
                ->map(fn (Clause $c) => "{$c->clause_ref} {$c->heading}\n{$c->text}")
                ->values()
                ->all();

            $vectors = null;
            for ($attempt = 1; $attempt <= self::EMBED_MAX_ATTEMPTS; $attempt++) {
                $vectors = $gateway->embed($texts);
                if ($vectors !== null) {
                    break;
                }

                if ($attempt < self::EMBED_MAX_ATTEMPTS) {
                    $delay = $this->embedRetryDelaySeconds($gateway, $attempt);
                    $this->warn("Embedding batch failed (attempt {$attempt}/".self::EMBED_MAX_ATTEMPTS."), retrying in {$delay}s.");
                    Sleep::sleep($delay);
                }
            }

            if ($vectors === null) {
                $stillMissing = Clause::whereNull('embedding')->count();

                if (++$pauses > $maxPauses) {
                    $this->warn("Embeddings paused: {$stillMissing} clauses still without embeddings. Giving up after {$maxPauses} pauses; the next boot resumes.");

                    return;
                }

                // Keep trying so embeddings fill in once the provider quota resets.
                $this->warn("Embeddings paused: {$stillMissing} clauses still without embeddings. Pause {$pauses}/{$maxPauses}, retrying in ".self::EMBED_PAUSE_SECONDS.'s.');
                Sleep::sleep(self::EMBED_PAUSE_SECONDS);

                continue;
            }

            $pauses = 0;

            if (count($vectors) !== $chunk->count()) {
                $this->warn('Embeddings paused: '.Clause::whereNull('embedding')->count().' clauses still without embeddings.');

                return;
            }

            foreach ($chunk->values() as $i => $clause) {
                $clause->update(['embedding' => new Vector($vectors[$i])]);
            }

            if (Clause::whereNull('embedding')->exists()) {
                Sleep::sleep(2);
            }
        }

        $embedded = Clause::whereNotNull('embedding')->count();
        $this->info("Embeddings stored: {$embedded}/{$total} clauses embedded.");
    }

    private function embedRetryDelaySeconds(LlmGateway $gateway, int $failedAttempt): int
    {
        $exponent = min($failedAttempt - 1, 4);
        $backoff = min(120, 10 * (2 ** $exponent));

        $providerDelay = $this->providerRetryDelaySeconds($gateway->lastEmbedFailure());

        // Cap the wait: a daily-quota retryDelay can be hours, and the loop retries anyway.
        return min(self::EMBED_PAUSE_SECONDS, max($backoff, $providerDelay ?? 0));
    }

    private function providerRetryDelaySeconds(?Throwable $exception): ?int
    {
        if ($exception instanceof RateLimitedException) {
            $exception = $exception->getPrevious() ?? $exception;
        }

        if (! $exception instanceof RequestException || $exception->response === null) {
            return null;
        }

        $retryAfter = $exception->response->header('Retry-After');
        if ($retryAfter !== null && $retryAfter !== '' && ctype_digit((string) $retryAfter)) {
            return (int) $retryAfter;
        }

        $details = $exception->response->json('error.details');
        if (! is_array($details)) {
            return null;
        }

        foreach ($details as $detail) {
            if (! is_array($detail) || ! isset($detail['retryDelay']) || ! is_string($detail['retryDelay'])) {
                continue;
            }

            if (preg_match('/^(\d+)s$/', $detail['retryDelay'], $matches) === 1) {
                return (int) $matches[1];
            }
        }

        return null;
    }
}
