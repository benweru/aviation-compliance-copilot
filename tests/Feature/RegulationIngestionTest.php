<?php

namespace Tests\Feature;

use App\Models\Clause;
use App\Services\LlmGateway;
use App\Services\Regulations\ClauseSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
