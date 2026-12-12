<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Http\Presenters\ReviewPresenter;
use App\Models\Application;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesApplications;
use Tests\TestCase;

class RegulatorVisualisationsTest extends TestCase
{
    use CreatesApplications, RefreshDatabase;

    public function test_queue_sla_summary_is_computed_from_real_submission_dates(): void
    {
        $inspector = User::factory()->inspector()->create();
        $ages = [2 => ApplicationStatus::Submitted, 7 => ApplicationStatus::UnderReview, 10 => ApplicationStatus::InfoRequested, 11 => ApplicationStatus::Submitted, 30 => ApplicationStatus::Approved];
        foreach ($ages as $days => $status) {
            $application = $this->submitApplication();
            Application::query()->whereKey($application->id)->update([
                'status' => $status,
                'submitted_at' => now()->subDays($days)->subMinutes(5),
                'decided_at' => $status === ApplicationStatus::Approved ? now() : null,
            ]);
        }

        $this->actingAs($inspector)->get(route('queue.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('queue/index')
                ->where('sla.sla_days', 10)
                ->where('sla.open', 4)
                ->where('sla.within', 1)
                ->where('sla.approaching', 2)
                ->where('sla.overdue', 1));
    }

    public function test_review_logbook_exposes_hours_against_kcaa_minimums(): void
    {
        $application = $this->submitApplication(null, ['declared_total_hours' => 45, 'declared_solo_hours' => 12, 'declared_cross_country_hours' => 6]);
        $application->extraction = ['logbook' => ['mode' => 'live', 'fields' => ['total_hours' => 34, 'solo_hours' => 12, 'cross_country_hours' => null]]];

        $hours = collect(ReviewPresenter::logbook($application)['hours'])->keyBy('key');

        $this->assertSame(40, $hours['total']['minimum']);
        $this->assertSame(10, $hours['solo']['minimum']);
        $this->assertSame(5, $hours['cross_country']['minimum']);
        $this->assertSame(34.0, $hours['total']['extracted']);
        $this->assertSame(45.0, $hours['total']['declared']);
        $this->assertNull($hours['cross_country']['extracted']);
        $this->assertSame(6.0, $hours['cross_country']['declared']);
    }
}
