<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Models\AuditEvent;
use App\Models\User;
use App\Services\Audit\AuditLog;
use App\Services\Workflow\ApplicationWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesApplications;
use Tests\TestCase;

class WithdrawalTest extends TestCase
{
    use CreatesApplications, RefreshDatabase;

    public function test_applicant_can_withdraw_from_submitted(): void
    {
        $applicant = User::factory()->applicant()->create();
        $application = $this->submitApplication($applicant);
        $workflow = app(ApplicationWorkflow::class);

        $workflow->withdraw($application, $applicant, 'No longer pursuing');

        $application->refresh();
        $this->assertSame(ApplicationStatus::Withdrawn, $application->status);
        $this->assertNull($application->inspector_id);
        $this->assertSame(
            ApplicationStatus::Withdrawn,
            $application->statusChanges->last()->to_status,
        );
    }

    public function test_withdraw_from_info_requested_and_under_review_clears_inspector(): void
    {
        $applicant = User::factory()->applicant()->create();
        $inspector = User::factory()->inspector()->create();
        $workflow = app(ApplicationWorkflow::class);

        $info = $this->submitApplication($applicant);
        $workflow->claim($info, $inspector);
        $workflow->decide($info, $inspector, ApplicationStatus::InfoRequested, 'Please clarify your medical expiry date.');
        $workflow->withdraw($info->fresh(), $applicant);
        $this->assertNull($info->fresh()->inspector_id);

        $review = $this->submitApplication($applicant);
        $workflow->claim($review, $inspector);
        $workflow->withdraw($review->fresh(), $applicant);
        $this->assertNull($review->fresh()->inspector_id);
    }

    public function test_withdraw_records_audit_event_and_chain_stays_valid(): void
    {
        $applicant = User::factory()->applicant()->create();
        $application = $this->submitApplication($applicant);

        app(ApplicationWorkflow::class)->withdraw($application, $applicant);

        $this->assertTrue(
            AuditEvent::query()->where('action', 'application.withdrawn')->exists(),
        );
        $this->assertNull(app(AuditLog::class)->verify());
    }

    public function test_withdrawn_application_is_not_claimable(): void
    {
        $applicant = User::factory()->applicant()->create();
        $inspector = User::factory()->inspector()->create();
        $application = $this->submitApplication($applicant);
        $workflow = app(ApplicationWorkflow::class);
        $workflow->withdraw($application, $applicant);

        $this->assertNull($workflow->claimNext($inspector));

        $this->actingAs($inspector)
            ->post(route('queue.claim-next'))
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    public function test_withdrawn_application_does_not_appear_in_waiting_queue_count(): void
    {
        $applicant = User::factory()->applicant()->create();
        $inspector = User::factory()->inspector()->create();
        $application = $this->submitApplication($applicant);
        app(ApplicationWorkflow::class)->withdraw($application, $applicant);

        $this->actingAs($inspector)
            ->get(route('queue.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('waiting', 0));
    }

    public function test_cannot_withdraw_after_final_decision_or_when_already_withdrawn(): void
    {
        $applicant = User::factory()->applicant()->create();
        $inspector = User::factory()->inspector()->create();
        $workflow = app(ApplicationWorkflow::class);

        foreach ([ApplicationStatus::Approved, ApplicationStatus::Rejected] as $decision) {
            $application = $this->submitApplication($applicant);
            $workflow->claim($application, $inspector);
            $workflow->decide($application, $inspector, $decision, 'The file is closed with this decision.');

            $this->actingAs($applicant)
                ->post(route('applications.withdraw', $application))
                ->assertForbidden();
        }

        $withdrawn = $this->submitApplication($applicant);
        $workflow->withdraw($withdrawn, $applicant);

        $this->actingAs($applicant)
            ->post(route('applications.withdraw', $withdrawn->fresh()))
            ->assertForbidden();
    }

    public function test_non_owner_applicant_and_inspector_cannot_withdraw(): void
    {
        $owner = User::factory()->applicant()->create();
        $otherApplicant = User::factory()->applicant()->create();
        $inspector = User::factory()->inspector()->create();
        $application = $this->submitApplication($owner);

        $this->actingAs($otherApplicant)
            ->post(route('applications.withdraw', $application))
            ->assertForbidden();

        $this->actingAs($inspector)
            ->post(route('applications.withdraw', $application))
            ->assertForbidden();
    }

    public function test_withdraw_over_http_redirects_with_success(): void
    {
        $applicant = User::factory()->applicant()->create();
        $application = $this->submitApplication($applicant);

        $this->actingAs($applicant)
            ->from(route('applications.show', $application))
            ->post(route('applications.withdraw', $application), ['reason' => 'Changed plans'])
            ->assertRedirect(route('applications.show', $application))
            ->assertSessionHas('success');

        $this->assertSame(ApplicationStatus::Withdrawn, $application->fresh()->status);
    }
}
