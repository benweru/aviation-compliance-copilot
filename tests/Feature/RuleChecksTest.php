<?php

namespace Tests\Feature;

use App\Enums\FindingSeverity;
use App\Models\Application;
use App\Models\Clause;
use App\Models\Finding;
use App\Services\Compliance\ComplianceCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesApplications;
use Tests\TestCase;

class RuleChecksTest extends TestCase
{
    use CreatesApplications, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ingestRegulations();
    }

    public function test_an_expired_medical_is_a_blocking_finding(): void
    {
        $application = $this->check(overrides: [
            'medical_certificate' => ['valid_until' => now()->subDays(10)->toDateString()],
        ]);

        $finding = $this->finding($application, 'medical.expired');

        $this->assertSame(FindingSeverity::Blocking, $finding->severity);
        $this->assertSame('Reg 41(e)', $finding->clause_ref);
        $this->assertTrue($finding->verified);
    }

    public function test_an_applicant_aged_16_is_below_the_minimum(): void
    {
        $application = $this->check([
            'date_of_birth' => now()->subYears(16)->subMonths(3)->toDateString(),
            'full_name' => 'Hassan Ali Abdi',
        ]);

        $finding = $this->finding($application, 'age.minimum');

        $this->assertSame(FindingSeverity::Blocking, $finding->severity);
        $this->assertSame('Reg 41(a)', $finding->clause_ref);
    }

    public function test_a_short_logbook_that_disagrees_with_the_form_raises_both_hour_findings(): void
    {
        $application = $this->check(
            ['declared_total_hours' => 45, 'full_name' => 'Lucy Chebet Kirui'],
            ['logbook' => ['total_hours' => 34]],
        );

        $minimum = $this->finding($application, 'hours.minimum');
        $mismatch = $this->finding($application, 'hours.mismatch');

        $this->assertSame(FindingSeverity::Blocking, $minimum->severity);
        $this->assertSame('Reg 44(1)', $minimum->clause_ref);
        $this->assertSame(FindingSeverity::Major, $mismatch->severity);
        $this->assertSame('Reg 31(1)', $mismatch->clause_ref);
        $this->assertNull($application->findings->firstWhere('rule_code', 'hours.solo'));
        $this->assertNull($application->findings->firstWhere('rule_code', 'hours.cross_country'));
    }

    public function test_a_middle_initial_is_a_minor_name_finding(): void
    {
        $application = $this->check(
            ['full_name' => 'Peter Kamau Ndegwa'],
            ['medical_certificate' => ['holder_name' => 'Peter K. Ndegwa']],
        );

        $finding = $this->finding($application, 'name.initial');

        $this->assertSame(FindingSeverity::Minor, $finding->severity);
        $this->assertNull($application->findings->firstWhere('rule_code', 'name.mismatch'));
    }

    public function test_a_different_name_is_a_major_finding(): void
    {
        $application = $this->check(overrides: [
            'medical_certificate' => ['holder_name' => 'James Otieno Ochieng'],
        ]);

        $finding = $this->finding($application, 'name.mismatch');

        $this->assertSame(FindingSeverity::Major, $finding->severity);
        $this->assertNull($application->findings->firstWhere('rule_code', 'name.initial'));
    }

    public function test_a_class_3_medical_is_not_enough_for_a_ppl(): void
    {
        $application = $this->check(['medical_class' => 3]);

        $finding = $this->finding($application, 'medical.class');

        $this->assertSame(FindingSeverity::Blocking, $finding->severity);
        $this->assertSame('Reg 41(e)', $finding->clause_ref);
    }

    public function test_a_clean_application_has_no_blocking_or_major_findings(): void
    {
        $application = $this->check();

        $attention = $application->findings->filter(
            fn (Finding $finding) => $finding->severity->needsAttention(),
        );

        $this->assertCount(0, $attention, $application->findings->pluck('rule_code')->implode(', '));
    }

    /** @param  array<string, mixed>  $declared
     * @param  array<string, array<string, mixed>>  $overrides
     */
    private function check(array $declared = [], array $overrides = []): Application
    {
        $declared = array_merge($this->validDeclared(), $declared);
        $application = $this->submitApplication(
            declared: $declared,
            documents: $this->matchingDocuments($declared, $overrides),
        );

        app(ComplianceCheck::class)->run($application);

        $application = $application->fresh();
        $this->assertSame('offline', $application->ai_mode);

        foreach ($application->findings as $finding) {
            $this->assertNotNull($finding->clause_id);
            $this->assertTrue(Clause::whereKey($finding->clause_id)->exists());
        }

        return $application;
    }

    private function finding(Application $application, string $code): Finding
    {
        $finding = $application->findings->firstWhere('rule_code', $code);
        $this->assertNotNull($finding, "Expected finding {$code}.");

        return $finding;
    }
}
