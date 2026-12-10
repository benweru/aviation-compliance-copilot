<?php

namespace Tests\Feature\Evaluation;

use App\Services\Evaluation\EvaluationRunner;
use Tests\TestCase;

class EvalDatasetTest extends TestCase
{
    private const KNOWN_CODES = [
        'medical.expired',
        'medical.class',
        'age.minimum',
        'dob.mismatch',
        'hours.minimum',
        'hours.solo',
        'hours.cross_country',
        'hours.mismatch',
        'name.mismatch',
        'name.initial',
    ];

    public function test_dataset_has_36_cases_with_unique_ids(): void
    {
        $cases = EvaluationRunner::cases();

        $this->assertCount(36, $cases);

        $ids = array_column($cases, 'id');
        $this->assertCount(36, array_unique($ids));
    }

    public function test_expected_codes_are_known_rule_codes(): void
    {
        $cases = EvaluationRunner::cases();
        $seen = [];

        foreach ($cases as $case) {
            foreach ($case['expected'] as $expected) {
                $this->assertContains($expected['code'], self::KNOWN_CODES, "Unknown code in {$case['id']}");
                $seen[$expected['code']] = true;
            }
        }

        foreach (self::KNOWN_CODES as $code) {
            $this->assertArrayHasKey($code, $seen, "Rule code {$code} is not covered by the dataset");
        }
    }

    public function test_at_least_four_injection_cases(): void
    {
        $cases = EvaluationRunner::cases();
        $injections = array_filter($cases, fn (array $case) => (bool) ($case['injection'] ?? false));

        $this->assertGreaterThanOrEqual(4, count($injections));
    }
}
