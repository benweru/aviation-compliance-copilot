<?php

namespace Tests\Feature\Evaluation;

use App\Models\EvalRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EvaluationPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ingestRegulations();
    }

    public function test_applicant_gets_403_on_page(): void
    {
        $applicant = User::factory()->applicant()->create();

        $this->actingAs($applicant)
            ->get(route('evaluation.index'))
            ->assertForbidden();
    }

    public function test_applicant_gets_403_on_run(): void
    {
        $applicant = User::factory()->applicant()->create();

        $this->actingAs($applicant)
            ->post(route('evaluation.store'))
            ->assertForbidden();
    }

    public function test_inspector_sees_latest_run(): void
    {
        $inspector = User::factory()->inspector()->create();

        EvalRun::create([
            'mode' => 'offline',
            'cases' => 36,
            'metrics' => [
                'cases' => 36,
                'micro' => ['tp' => 20, 'fp' => 0, 'fn' => 0, 'precision' => 1.0, 'recall' => 1.0],
                'citation_accuracy' => 1.0,
                'injection' => ['total' => 4, 'passed' => 4],
                'per_code' => [
                    'medical.expired' => ['tp' => 3, 'fp' => 0, 'fn' => 0, 'precision' => 1.0, 'recall' => 1.0],
                ],
                'failing_cases' => [],
            ],
            'per_case' => [],
        ]);

        $this->actingAs($inspector)
            ->get(route('evaluation.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('evaluation/index')
                ->where('latestRun.mode', 'offline')
                ->where('latestRun.cases', 36)
                ->where('latestRun.citation_accuracy', 1)
                ->where('latestRun.injection.passed', 4)
                ->has('latestRun.per_code')
                ->has('latestRun.failing_cases')
            );
    }

    public function test_inspector_run_stores_eval_run(): void
    {
        $inspector = User::factory()->inspector()->create();

        $this->actingAs($inspector)
            ->post(route('evaluation.store'))
            ->assertRedirect(route('evaluation.index'));

        $this->assertSame(1, EvalRun::count());
        $run = EvalRun::first();
        $this->assertSame('offline', $run->mode);
        $this->assertSame(36, $run->cases);
    }

    public function test_run_is_throttled_after_three(): void
    {
        $inspector = User::factory()->inspector()->create();

        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($inspector)
                ->post(route('evaluation.store'))
                ->assertRedirect(route('evaluation.index'));
        }

        $this->actingAs($inspector)
            ->post(route('evaluation.store'))
            ->assertTooManyRequests();
    }
}
