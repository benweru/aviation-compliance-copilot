<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Exceptions\InvalidTransition;
use App\Models\User;
use App\Services\Workflow\ApplicationWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Concerns\CreatesApplications;
use Tests\TestCase;

class WorkflowTest extends TestCase
{
    use CreatesApplications, RefreshDatabase;

    public function test_submit_claim_and_approve(): void
    {
        $applicant = User::factory()->applicant()->create();
        $inspector = User::factory()->inspector()->create();
        $workflow = app(ApplicationWorkflow::class);
        $reason = 'All PPL(A) requirements are met.';

        $application = $workflow->submit($applicant, $this->validDeclared(), []);

        $this->assertSame(ApplicationStatus::Submitted, $application->status);
        $this->assertCount(1, $application->statusChanges);
        $this->assertNull($application->statusChanges->first()->from_status);
        $this->assertSame(ApplicationStatus::Submitted, $application->statusChanges->first()->to_status);

        $workflow->claim($application, $inspector);
        $application->refresh();

        $this->assertSame(ApplicationStatus::UnderReview, $application->status);
        $this->assertSame($inspector->id, $application->inspector_id);
        $this->assertNotNull($application->claimed_at);

        $workflow->decide($application, $inspector, ApplicationStatus::Approved, $reason);
        $application->refresh();

        $this->assertSame(ApplicationStatus::Approved, $application->status);
        $this->assertNotNull($application->decided_at);
        $this->assertSame($reason, $application->statusChanges->last()->reason);
        $this->assertSame(ApplicationStatus::Approved, $application->statusChanges->last()->to_status);
    }

    public function test_a_short_reason_is_rejected_in_the_service_and_over_http(): void
    {
        $inspector = User::factory()->inspector()->create();
        $application = $this->submitApplication();
        $workflow = app(ApplicationWorkflow::class);
        $workflow->claim($application, $inspector);

        try {
            $workflow->decide($application, $inspector, ApplicationStatus::Approved, 'too short');
            $this->fail('A short reason should be rejected.');
        } catch (InvalidArgumentException) {
            $this->assertSame(ApplicationStatus::UnderReview, $application->fresh()->status);
        }

        $this->actingAs($inspector)
            ->from(route('review.show', $application))
            ->post(route('review.decide', $application), [
                'decision' => 'approved',
                'reason' => 'too short',
            ])
            ->assertRedirect(route('review.show', $application))
            ->assertSessionHasErrors('reason');

        $this->assertSame(ApplicationStatus::UnderReview, $application->fresh()->status);
    }

    public function test_approving_an_unclaimed_application_is_rejected(): void
    {
        $inspector = User::factory()->inspector()->create();
        $application = $this->submitApplication();

        $this->expectException(InvalidTransition::class);

        app(ApplicationWorkflow::class)->decide(
            $application,
            $inspector,
            ApplicationStatus::Approved,
            'This file was never claimed by an inspector.',
        );
    }

    public function test_approved_and_rejected_applications_cannot_change_again(): void
    {
        $workflow = app(ApplicationWorkflow::class);
        $inspector = User::factory()->inspector()->create();

        foreach ([ApplicationStatus::Approved, ApplicationStatus::Rejected] as $decision) {
            $application = $this->submitApplication();
            $workflow->claim($application, $inspector);
            $workflow->decide($application, $inspector, $decision, 'The file is closed with this decision.');

            foreach ([ApplicationStatus::Approved, ApplicationStatus::Rejected, ApplicationStatus::InfoRequested] as $again) {
                try {
                    $workflow->decide($application->fresh(), $inspector, $again, 'Trying to change a closed file.');
                    $this->fail("{$decision->value} accepted a second decision.");
                } catch (InvalidTransition) {
                    $this->assertSame($decision, $application->fresh()->status);
                }
            }

            try {
                $workflow->claim($application->fresh(), $inspector);
                $this->fail("{$decision->value} accepted a new claim.");
            } catch (InvalidTransition) {
                $this->assertSame($decision, $application->fresh()->status);
            }
        }
    }

    public function test_claim_next_takes_the_oldest_submitted_application_then_stops(): void
    {
        $older = $this->submitApplication();
        $newer = $this->submitApplication();
        $older->update(['submitted_at' => now()->subDays(4)]);
        $newer->update(['submitted_at' => now()->subDay()]);

        $inspector = User::factory()->inspector()->create();
        $workflow = app(ApplicationWorkflow::class);

        $first = $workflow->claimNext($inspector);
        $second = $workflow->claimNext($inspector);

        $this->assertNotNull($first);
        $this->assertNotNull($second);
        $this->assertSame($older->id, $first->id);
        $this->assertSame($newer->id, $second->id);
        $this->assertNotSame($first->id, $second->id);
        $this->assertNull($workflow->claimNext($inspector));
    }

    public function test_status_transitions_match_the_documented_table(): void
    {
        // Submitted -> under review.
        // Under review -> approved, rejected, or info requested.
        // Info requested -> submitted only.
        // Approved and rejected are final.
        $allowed = [
            ApplicationStatus::Submitted->value => [ApplicationStatus::UnderReview],
            ApplicationStatus::UnderReview->value => [
                ApplicationStatus::Approved,
                ApplicationStatus::Rejected,
                ApplicationStatus::InfoRequested,
            ],
            ApplicationStatus::InfoRequested->value => [ApplicationStatus::Submitted],
            ApplicationStatus::Approved->value => [],
            ApplicationStatus::Rejected->value => [],
        ];

        foreach (ApplicationStatus::cases() as $from) {
            foreach (ApplicationStatus::cases() as $to) {
                $expect = in_array($to, $allowed[$from->value], true);

                $this->assertSame(
                    $expect,
                    $from->canTransitionTo($to),
                    "{$from->value} -> {$to->value}",
                );
            }
        }

        $this->assertTrue(ApplicationStatus::InfoRequested->canTransitionTo(ApplicationStatus::Submitted));
        $this->assertTrue(ApplicationStatus::Approved->isFinal());
        $this->assertTrue(ApplicationStatus::Rejected->isFinal());
    }

    public function test_a_stale_claim_cannot_steal_an_application_from_another_inspector(): void
    {
        $application = $this->submitApplication();
        $stale = $application->fresh();
        $inspectorA = User::factory()->inspector()->create();
        $inspectorB = User::factory()->inspector()->create();
        $workflow = app(ApplicationWorkflow::class);

        $workflow->claim($application, $inspectorA);

        try {
            $workflow->claim($stale, $inspectorB);
            $this->fail('A stale claim should not overwrite the inspector.');
        } catch (InvalidTransition) {
            // expected
        }

        $fresh = $application->fresh();
        $this->assertSame($inspectorA->id, $fresh->inspector_id);
        $this->assertSame(ApplicationStatus::UnderReview, $fresh->status);
        $this->assertSame(1, $fresh->statusChanges()->where('to_status', ApplicationStatus::UnderReview)->count());
    }

    public function test_a_stale_decide_cannot_overwrite_a_recorded_decision(): void
    {
        $application = $this->submitApplication();
        $inspectorA = User::factory()->inspector()->create();
        $inspectorB = User::factory()->inspector()->create();
        $workflow = app(ApplicationWorkflow::class);
        $workflow->claim($application, $inspectorA);

        $stale = $application->fresh();
        $workflow->decide($application, $inspectorA, ApplicationStatus::Approved, 'All PPL(A) requirements are met.');

        try {
            $workflow->decide($stale, $inspectorB, ApplicationStatus::Rejected, 'Trying to overwrite a closed decision.');
            $this->fail('A stale decide should not overwrite the decision.');
        } catch (InvalidTransition) {
            // expected
        }

        $fresh = $application->fresh();
        $this->assertSame(ApplicationStatus::Approved, $fresh->status);
        $this->assertSame($inspectorA->id, $fresh->inspector_id);
        $this->assertSame(1, $fresh->statusChanges()->whereIn('to_status', [
            ApplicationStatus::Approved,
            ApplicationStatus::Rejected,
            ApplicationStatus::InfoRequested,
        ])->count());
    }

    public function test_submit_assigns_sequential_pel_reference_numbers(): void
    {
        $applicant = User::factory()->applicant()->create();
        $workflow = app(ApplicationWorkflow::class);

        $first = $workflow->submit($applicant, $this->validDeclared(), []);
        $second = $workflow->submit($applicant, $this->validDeclared(), []);

        $year = now()->year;
        $this->assertMatchesRegularExpression('/\APEL-'.$year.'-\d{5}\z/', $first->reference);
        $this->assertMatchesRegularExpression('/\APEL-'.$year.'-\d{5}\z/', $second->reference);
        $this->assertNotSame($first->reference, $second->reference);
        $this->assertSame(
            ((int) substr($first->reference, -5)) + 1,
            (int) substr($second->reference, -5),
        );
    }
}
