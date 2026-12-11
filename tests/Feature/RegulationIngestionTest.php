<?php

namespace Tests\Feature;

use App\Models\Clause;
use App\Services\LlmGateway;
use App\Services\Regulations\ClauseSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Sleep;
use Laravel\Ai\Exceptions\RateLimitedException;
use Pgvector\Laravel\Vector;
use Tests\TestCase;

class RegulationIngestionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ingestRegulations();
    }

    public function test_the_command_ingests_citable_clauses(): void
    {
        $this->assertGreaterThan(200, Clause::count());

        $this->assertTrue(Clause::where('regulation_number', 41)->exists());
        $this->assertTrue(Clause::where('regulation_number', 212)->exists());

        $this->assertStringContainsString(
            'Class 2 Medical Certificate',
            Clause::where('clause_ref', 'Reg 41(e)')->value('text'),
        );
        $this->assertStringContainsString(
            'seventeen',
            Clause::where('clause_ref', 'Reg 41(a)')->value('text'),
        );
        $this->assertStringContainsString(
            '40 hours',
            Clause::where('clause_ref', 'Reg 44(1)')->value('text'),
        );

        $refs = Clause::pluck('clause_ref');
        $this->assertSame($refs->count(), $refs->unique()->count());
    }

    public function test_ingesting_again_does_not_duplicate_rows(): void
    {
        $count = Clause::count();

        $this->ingestRegulations();

        $this->assertSame($count, Clause::count());
    }

    public function test_search_is_full_text_only_and_refs_normalise(): void
    {
        $this->assertFalse(app(LlmGateway::class)->isOnline());
        $this->assertSame(0, Clause::whereNotNull('embedding')->count());

        $results = app(ClauseSearch::class)->search('medical certificate private pilot');

        $this->assertNotEmpty($results);
        $this->assertInstanceOf(Clause::class, $results->first());

        $this->assertSame('Reg 41(e)', ClauseSearch::normaliseRef('Regulation 41 (e)'));
        $this->assertSame('Reg 44(1)', ClauseSearch::normaliseRef('reg. 44(1)'));
    }

    public function test_search_keeps_keyword_hits_when_embed_throws(): void
    {
        $clause = Clause::where('clause_ref', 'Reg 41(e)')->firstOrFail();
        $clause->update(['embedding' => new Vector(array_fill(0, 768, 0.01))]);

        $this->app->instance(LlmGateway::class, new ThrowingEmbedGatewayDouble);

        $results = app(ClauseSearch::class)->search('medical certificate private pilot');

        $this->assertNotEmpty($results);
        $this->assertTrue($results->contains(fn (Clause $c) => $c->clause_ref === 'Reg 41(e)'));
    }

    public function test_embed_only_embeds_only_clauses_missing_embeddings(): void
    {
        Sleep::fake();

        $alreadyEmbedded = Clause::where('clause_ref', 'Reg 41(e)')->firstOrFail();
        $alreadyEmbedded->update([
            'embedding' => new Vector(array_fill(0, 768, 0.42)),
        ]);
        $expectedEmbeddedCount = Clause::count() - 1;

        $gateway = new RecordingEmbedGatewayDouble;
        $this->app->instance(LlmGateway::class, $gateway);

        $this->artisan('avco:ingest-regulations', ['--embed-only' => true])->assertSuccessful();

        $this->assertSame($expectedEmbeddedCount, count($gateway->receivedTexts));
        $this->assertFalse(
            collect($gateway->receivedTexts)->contains(
                fn (string $text) => str_starts_with($text, $alreadyEmbedded->clause_ref.' '),
            ),
        );

        $this->assertSame(Clause::count(), Clause::whereNotNull('embedding')->count());
        $alreadyEmbedded->refresh();
        $this->assertSame(0.42, $alreadyEmbedded->embedding->toArray()[0]);
    }

    public function test_embed_only_exits_successfully_when_embeddings_are_rate_limited(): void
    {
        Sleep::fake();

        $this->app->instance(LlmGateway::class, new RateLimitedEmbedGatewayDouble);

        $this->artisan('avco:ingest-regulations', ['--embed-only' => true, '--max-pauses' => 2])
            ->expectsOutputToContain('Pause 1/2, retrying in 300s')
            ->expectsOutputToContain('Giving up after 2 pauses')
            ->assertSuccessful();

        $this->assertSame(Clause::count(), Clause::whereNull('embedding')->count());
        // Provider retry delays are capped at 5 minutes, so nothing ever waits longer.
        Sleep::assertSlept(fn ($duration) => $duration->totalSeconds > 300, 0);
    }

    public function test_the_pause_counter_resets_after_a_batch_succeeds(): void
    {
        Sleep::fake();

        // Two batches each need one full pause (8 failed attempts) before they succeed;
        // a third never does. With --max-pauses=1 both pauses are only allowed because
        // the counter resets after each successful batch.
        $this->app->instance(LlmGateway::class, new FlakyEmbedGatewayDouble);

        $this->artisan('avco:ingest-regulations', ['--embed-only' => true, '--max-pauses' => 1])
            ->expectsOutputToContain('Giving up after 1 pauses')
            ->assertSuccessful();

        $this->assertSame(40, Clause::whereNotNull('embedding')->count());
    }
}

class FlakyEmbedGatewayDouble extends LlmGateway
{
    private int $calls = 0;

    public function isOnline(): bool
    {
        return true;
    }

    public function embed(array $texts): ?array
    {
        $this->calls++;

        // Calls 9 and 18 succeed (after 8 failures each); every other call is rate limited.
        if (in_array($this->calls, [9, 18], true)) {
            return array_map(fn () => array_fill(0, 768, 0.1), $texts);
        }

        $this->lastEmbedFailure = RateLimitedException::forProvider('gemini', 429);

        return null;
    }
}

class ThrowingEmbedGatewayDouble extends LlmGateway
{
    public function isOnline(): bool
    {
        return true;
    }

    public function embed(array $texts): ?array
    {
        throw new \RuntimeException('Embeddings unavailable.');
    }
}

class RecordingEmbedGatewayDouble extends LlmGateway
{
    /** @var list<string> */
    public array $receivedTexts = [];

    public function isOnline(): bool
    {
        return true;
    }

    public function embed(array $texts): ?array
    {
        array_push($this->receivedTexts, ...$texts);

        return array_map(
            fn (string $text) => array_fill(0, 768, 0.01),
            $texts,
        );
    }
}

class RateLimitedEmbedGatewayDouble extends LlmGateway
{
    public function isOnline(): bool
    {
        return true;
    }

    public function embed(array $texts): ?array
    {
        $this->lastEmbedFailure = RateLimitedException::forProvider('gemini', 429);

        return null;
    }
}
