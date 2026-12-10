<?php

namespace Tests\Feature;

use App\Models\Clause;
use App\Services\Compliance\CitationVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CitationVerifierTest extends TestCase
{
    use RefreshDatabase;

    private const QUOTE = 'be in possession of a valid Class 2 Medical Certificate';

    protected function setUp(): void
    {
        parent::setUp();

        $this->ingestRegulations();
    }

    public function test_an_unknown_ref_is_rejected(): void
    {
        $result = app(CitationVerifier::class)->verify([
            'clause_ref' => 'Reg 999(z)',
            'quote' => 'This regulation does not exist in the book at all.',
        ]);

        $this->assertNull($result);
    }

    public function test_an_exact_quote_from_the_clause_is_verified(): void
    {
        $clause = Clause::where('clause_ref', 'Reg 41(e)')->firstOrFail();

        $this->assertGreaterThanOrEqual(30, mb_strlen(self::QUOTE));
        $this->assertStringContainsString(self::QUOTE, $clause->text);

        $result = app(CitationVerifier::class)->verify([
            'clause_ref' => 'Reg 41(e)',
            'quote' => self::QUOTE,
        ]);

        $this->assertNotNull($result);
        $this->assertTrue($result['verified']);
        $this->assertSame('Reg 41(e)', $result['clause_ref']);
        $this->assertSame(self::QUOTE, $result['clause_quote']);
        $this->assertTrue($result['clause']->is($clause));
    }

    public function test_an_invented_quote_is_kept_but_not_verified(): void
    {
        $clause = Clause::where('clause_ref', 'Reg 41(e)')->firstOrFail();

        $result = app(CitationVerifier::class)->verify([
            'clause_ref' => 'Reg 41(e)',
            'quote' => 'The applicant must hold a valid unicorn licence issued on the moon.',
        ]);

        $this->assertNotNull($result);
        $this->assertFalse($result['verified']);
        $this->assertSame('Reg 41(e)', $result['clause_ref']);
        $this->assertSame($clause->excerpt(), $result['clause_quote']);
    }

    public function test_a_ref_outside_the_allowed_list_is_rejected(): void
    {
        $result = app(CitationVerifier::class)->verify([
            'clause_ref' => 'Reg 41(e)',
            'quote' => self::QUOTE,
        ], ['Reg 44(1)']);

        $this->assertNull($result);
    }

    public function test_a_loose_ref_is_normalised_and_verified(): void
    {
        $result = app(CitationVerifier::class)->verify([
            'clause_ref' => 'Regulation 41 (e)',
            'quote' => self::QUOTE,
        ]);

        $this->assertNotNull($result);
        $this->assertTrue($result['verified']);
        $this->assertSame('Reg 41(e)', $result['clause_ref']);
        $this->assertSame(self::QUOTE, $result['clause_quote']);
    }
}
