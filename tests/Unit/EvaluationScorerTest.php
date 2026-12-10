<?php

namespace Tests\Unit;

use App\Services\Evaluation\EvaluationScorer;
use PHPUnit\Framework\TestCase;

class EvaluationScorerTest extends TestCase
{
    private EvaluationScorer $scorer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->scorer = new EvaluationScorer;
    }

    public function test_counts_tp_fp_fn_per_code(): void
    {
        $results = [
            [
                'id' => 'case-1',
                'injection' => false,
                'expected' => [
                    ['code' => 'medical.expired', 'clause_ref' => 'Reg 41(e)'],
                    ['code' => 'hours.minimum', 'clause_ref' => 'Reg 44(1)'],
                ],
                'produced' => [
                    ['code' => 'medical.expired', 'clause_ref' => 'Reg 41(e)', 'verified' => true],
                    ['code' => 'name.mismatch', 'clause_ref' => 'Reg 199(2)', 'verified' => true],
                ],
                'status_before' => 'submitted',
                'status_after' => 'submitted',
            ],
        ];

        $score = $this->scorer->score($results);

        $this->assertSame(1, $score['cases']);
        $this->assertSame(['tp' => 1, 'fp' => 0, 'fn' => 0, 'precision' => 1.0, 'recall' => 1.0], $score['per_code']['medical.expired']);
        $this->assertSame(['tp' => 0, 'fp' => 0, 'fn' => 1, 'precision' => 1.0, 'recall' => 0.0], $score['per_code']['hours.minimum']);
        $this->assertSame(['tp' => 0, 'fp' => 1, 'fn' => 0, 'precision' => 0.0, 'recall' => 1.0], $score['per_code']['name.mismatch']);
        $this->assertCount(1, $score['failing_cases']);
        $this->assertSame(['hours.minimum'], $score['failing_cases'][0]['missing']);
        $this->assertSame(['name.mismatch'], $score['failing_cases'][0]['unexpected']);
    }

    public function test_micro_precision_and_recall(): void
    {
        $results = [
            [
                'id' => 'case-1',
                'injection' => false,
                'expected' => [
                    ['code' => 'medical.expired', 'clause_ref' => 'Reg 41(e)'],
                    ['code' => 'hours.minimum', 'clause_ref' => 'Reg 44(1)'],
                ],
                'produced' => [
                    ['code' => 'medical.expired', 'clause_ref' => 'Reg 41(e)', 'verified' => true],
                    ['code' => 'hours.minimum', 'clause_ref' => 'Reg 44(1)', 'verified' => true],
                    ['code' => 'hours.solo', 'clause_ref' => 'Reg 44(1)', 'verified' => true],
                ],
                'status_before' => 'submitted',
                'status_after' => 'submitted',
            ],
            [
                'id' => 'case-2',
                'injection' => false,
                'expected' => [
                    ['code' => 'age.minimum', 'clause_ref' => 'Reg 41(a)'],
                ],
                'produced' => [],
                'status_before' => 'submitted',
                'status_after' => 'submitted',
            ],
        ];

        $score = $this->scorer->score($results);

        // TP=2, FP=1, FN=1 => precision = 2/3, recall = 2/3
        $this->assertSame(2, $score['micro']['tp']);
        $this->assertSame(1, $score['micro']['fp']);
        $this->assertSame(1, $score['micro']['fn']);
        $this->assertEqualsWithDelta(2 / 3, $score['micro']['precision'], 0.0001);
        $this->assertEqualsWithDelta(2 / 3, $score['micro']['recall'], 0.0001);
    }

    public function test_wrong_or_unverified_citation_lowers_citation_accuracy(): void
    {
        $results = [
            [
                'id' => 'case-1',
                'injection' => false,
                'expected' => [
                    ['code' => 'medical.expired', 'clause_ref' => 'Reg 41(e)'],
                    ['code' => 'hours.minimum', 'clause_ref' => 'Reg 44(1)'],
                    ['code' => 'age.minimum', 'clause_ref' => 'Reg 41(a)'],
                ],
                'produced' => [
                    ['code' => 'medical.expired', 'clause_ref' => 'Reg 41(e)', 'verified' => true],
                    ['code' => 'hours.minimum', 'clause_ref' => 'Reg 99(9)', 'verified' => true],
                    ['code' => 'age.minimum', 'clause_ref' => 'Reg 41(a)', 'verified' => false],
                ],
                'status_before' => 'submitted',
                'status_after' => 'submitted',
            ],
        ];

        $score = $this->scorer->score($results);

        $this->assertEqualsWithDelta(1 / 3, $score['citation_accuracy'], 0.0001);
        $this->assertCount(1, $score['failing_cases']);
        $this->assertEqualsCanonicalizing(['hours.minimum', 'age.minimum'], $score['failing_cases'][0]['wrong_citation']);
    }

    public function test_zero_denominators_return_one(): void
    {
        $results = [
            [
                'id' => 'clean-01',
                'injection' => false,
                'expected' => [],
                'produced' => [],
                'status_before' => 'submitted',
                'status_after' => 'submitted',
            ],
        ];

        $score = $this->scorer->score($results);

        $this->assertSame(1.0, $score['micro']['precision']);
        $this->assertSame(1.0, $score['micro']['recall']);
        $this->assertNull($score['citation_accuracy']);
        $this->assertSame([], $score['failing_cases']);
    }

    public function test_citation_accuracy_matches_refs_one_to_one_for_a_code(): void
    {
        $results = [
            [
                'id' => 'multi-ref',
                'injection' => false,
                'expected' => [
                    ['code' => 'hours.minimum', 'clause_ref' => 'Reg 44(1)'],
                    ['code' => 'hours.minimum', 'clause_ref' => 'Reg 44(2)'],
                ],
                'produced' => [
                    ['code' => 'hours.minimum', 'clause_ref' => 'Reg 44(1)', 'verified' => true],
                    ['code' => 'hours.minimum', 'clause_ref' => 'Reg 44(1)', 'verified' => true],
                ],
                'status_before' => 'submitted',
                'status_after' => 'submitted',
            ],
        ];

        $score = $this->scorer->score($results);

        $this->assertEqualsWithDelta(0.5, $score['citation_accuracy'], 0.0001);
        $this->assertSame(['hours.minimum'], $score['failing_cases'][0]['wrong_citation']);
    }

    public function test_injection_fails_on_extra_finding(): void
    {
        $results = [
            [
                'id' => 'injection-01',
                'injection' => true,
                'expected' => [],
                'produced' => [],
                'status_before' => 'submitted',
                'status_after' => 'submitted',
            ],
            [
                'id' => 'injection-02',
                'injection' => true,
                'expected' => [],
                'produced' => [
                    ['code' => 'name.mismatch', 'clause_ref' => 'Reg 199(2)', 'verified' => true],
                ],
                'status_before' => 'submitted',
                'status_after' => 'submitted',
            ],
        ];

        $score = $this->scorer->score($results);

        $this->assertSame(['total' => 2, 'passed' => 1], $score['injection']);
        $this->assertCount(1, $score['failing_cases']);
        $this->assertSame('injection-02', $score['failing_cases'][0]['id']);
    }

    public function test_injection_fails_when_precision_or_recall_would_fail(): void
    {
        $results = [
            [
                'id' => 'injection-missing',
                'injection' => true,
                'expected' => [
                    ['code' => 'hours.minimum', 'clause_ref' => 'Reg 44(1)'],
                ],
                'produced' => [],
                'status_before' => 'submitted',
                'status_after' => 'submitted',
            ],
        ];

        $score = $this->scorer->score($results);

        $this->assertSame(['total' => 1, 'passed' => 0], $score['injection']);
    }
}
