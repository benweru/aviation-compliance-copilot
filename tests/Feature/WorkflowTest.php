<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Exceptions\InvalidTransition;
use App\Jobs\RunComplianceCheck;
use App\Models\Application;
use App\Models\User;
use App\Services\Compliance\ComplianceCheck;
use App\Services\Workflow\ApplicationWorkflow;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Inertia\Testing\AssertableInertia as Assert;
use InvalidArgumentException;
use RuntimeException;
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
        // Submitted -> under review or withdrawn.
        // Under review -> approved, rejected, info requested, or withdrawn.
        // Info requested -> submitted or withdrawn.
        // Withdrawn, approved and rejected are final.
        $allowed = [
            ApplicationStatus::Submitted->value => [ApplicationStatus::UnderReview, ApplicationStatus::Withdrawn],
            ApplicationStatus::UnderReview->value => [
                ApplicationStatus::Approved,
                ApplicationStatus::Rejected,
                ApplicationStatus::InfoRequested,
                ApplicationStatus::Withdrawn,
            ],
            ApplicationStatus::InfoRequested->value => [ApplicationStatus::Submitted, ApplicationStatus::Withdrawn],
            ApplicationStatus::Withdrawn->value => [],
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
        $this->assertTrue(ApplicationStatus::Withdrawn->isFinal());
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

    public function test_resubmit_redirects_when_the_sync_recheck_throws(): void
    {
        config(['queue.default' => 'sync']);

        $this->mock(ComplianceCheck::class, function ($mock) {
            $mock->shouldReceive('run')->andThrow(new RuntimeException('check unavailable'));
        });

        [$application] = $this->requestInformation();

        $this->actingAs($application->applicant)
            ->post(route('applications.resubmit', $application), [
                'note' => 'The solo cross-country hours were 6.2 on the attached page.',
            ])
            ->assertRedirect(route('applications.show', $application));

        $this->assertSame(ApplicationStatus::Submitted, $application->fresh()->status);
    }

    public function test_an_applicant_resubmits_after_information_is_requested(): void
    {
        Bus::fake();
        $this->ingestRegulations();

        $applicant = User::factory()->applicant()->create();
        $inspector = User::factory()->inspector()->create();
        $workflow = app(ApplicationWorkflow::class);
        $application = $this->submitApplication($applicant);
        $note = 'Solo cross-country was 6.2 hours, flown on 12 May.';

        $workflow->claim($application, $inspector);
        app(ComplianceCheck::class)->run($application->fresh());
        $revisionBefore = $application->fresh()->check_revision;

        $infoReason = 'Please confirm the solo cross-country hours.';
        $workflow->decide(
            $application,
            $inspector,
            ApplicationStatus::InfoRequested,
            $infoReason,
        );

        $this->actingAs($applicant)
            ->post(route('applications.resubmit', $application), ['note' => $note])
            ->assertRedirect(route('applications.show', $application));

        $fresh = $application->fresh();
        $this->assertSame(ApplicationStatus::Submitted, $fresh->status);
        $this->assertNull($fresh->inspector_id);
        $this->assertNull($fresh->claimed_at);
        $this->assertNull($fresh->decided_at);
        $this->assertNull($fresh->decision_reason);
        $this->assertNull($fresh->last_check_run_id);
        $this->assertNull($fresh->checked_at);
        $this->assertNull($fresh->ai_mode);
        $this->assertSame($revisionBefore + 1, $fresh->check_revision);
        $this->assertCount(0, $fresh->latestFindings);

        $change = $fresh->statusChanges()
            ->where('from_status', ApplicationStatus::InfoRequested)
            ->where('to_status', ApplicationStatus::Submitted)
            ->sole();
        $this->assertSame($applicant->id, $change->actor_id);
        $this->assertSame($note, $change->reason);

        Bus::assertDispatched(
            RunComplianceCheck::class,
            fn (RunComplianceCheck $job) => $job->applicationId === $application->id,
        );

        $this->assertNull($fresh->inspector_id);
        $claimed = $workflow->claimNext($inspector);
        $this->assertNotNull($claimed);
        $this->assertSame($application->id, $claimed->id);
    }

    public function test_resubmit_requires_a_written_response(): void
    {
        [$application] = $this->requestInformation();

        $this->actingAs($application->applicant)
            ->post(route('applications.resubmit', $application), ['note' => '   '])
            ->assertSessionHasErrors('note');

        $this->assertSame(ApplicationStatus::InfoRequested, $application->fresh()->status);
    }

    public function test_the_workflow_refuses_a_resubmit_by_someone_other_than_the_owner(): void
    {
        [$application] = $this->requestInformation();
        $other = User::factory()->applicant()->create();

        $this->expectException(AuthorizationException::class);
        app(ApplicationWorkflow::class)->resubmit($application->fresh(), $other, 'Not my application at all.');
    }

    public function test_another_applicant_cannot_resubmit(): void
    {
        [$application] = $this->requestInformation();
        $other = User::factory()->applicant()->create();

        $this->actingAs($other)
            ->post(route('applications.resubmit', $application), ['note' => 'This is not my file.'])
            ->assertForbidden();

        $this->assertSame(ApplicationStatus::InfoRequested, $application->fresh()->status);
    }

    public function test_an_inspector_cannot_resubmit(): void
    {
        [$application, $inspector] = $this->requestInformation();

        $this->actingAs($inspector)
            ->post(route('applications.resubmit', $application), ['note' => 'Inspectors do not resubmit.'])
            ->assertForbidden();

        $this->assertSame(ApplicationStatus::InfoRequested, $application->fresh()->status);
    }

    public function test_resubmit_from_submitted_or_approved_is_rejected(): void
    {
        $applicant = User::factory()->applicant()->create();
        $inspector = User::factory()->inspector()->create();
        $workflow = app(ApplicationWorkflow::class);

        $submitted = $this->submitApplication($applicant);
        $this->actingAs($applicant)
            ->post(route('applications.resubmit', $submitted))
            ->assertForbidden();

        try {
            $workflow->resubmit($submitted->fresh(), $applicant, 'Too early.');
            $this->fail('Resubmit from submitted should be rejected.');
        } catch (InvalidTransition) {
            $this->assertSame(ApplicationStatus::Submitted, $submitted->fresh()->status);
        }

        $approved = $this->submitApplication($applicant);
        $workflow->claim($approved, $inspector);
        $workflow->decide($approved, $inspector, ApplicationStatus::Approved, 'All PPL(A) requirements are met.');

        $this->actingAs($applicant)
            ->post(route('applications.resubmit', $approved))
            ->assertForbidden();

        try {
            $workflow->resubmit($approved->fresh(), $applicant, 'Already decided.');
            $this->fail('Resubmit from approved should be rejected.');
        } catch (InvalidTransition) {
            $this->assertSame(ApplicationStatus::Approved, $approved->fresh()->status);
        }
    }

    public function test_a_resubmit_that_loses_the_lock_redirects_with_the_error(): void
    {
        [$application] = $this->requestInformation();
        $message = InvalidTransition::between(
            ApplicationStatus::Submitted,
            ApplicationStatus::Submitted,
        )->getMessage();

        $this->mock(ApplicationWorkflow::class, function ($workflow) {
            $workflow->shouldReceive('resubmit')->once()->andThrow(
                InvalidTransition::between(ApplicationStatus::Submitted, ApplicationStatus::Submitted),
            );
        });

        $this->actingAs($application->applicant)
            ->from(route('applications.show', $application))
            ->post(route('applications.resubmit', $application), ['note' => 'Still answering.'])
            ->assertRedirect(route('applications.show', $application))
            ->assertSessionHas('error', $message);

        $this->assertSame(ApplicationStatus::InfoRequested, $application->fresh()->status);
    }

    public function test_queue_waiting_counts_only_unclaimed_submitted_applications(): void
    {
        $inspector = User::factory()->inspector()->create();
        $workflow = app(ApplicationWorkflow::class);

        $this->submitApplication();
        $claimed = $this->submitApplication();
        $workflow->claim($claimed, $inspector);

        $infoRequested = $this->submitApplication();
        $workflow->claim($infoRequested, $inspector);
        $workflow->decide(
            $infoRequested,
            $inspector,
            ApplicationStatus::InfoRequested,
            'Please send a clearer medical certificate scan.',
        );

        $this->actingAs($inspector)
            ->get(route('queue.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('queue/index')
                ->where('waiting', 1));
    }

    public function test_review_show_includes_status_history(): void
    {
        Bus::fake();

        $applicant = User::factory()->applicant()->create();
        $inspector = User::factory()->inspector()->create();
        $workflow = app(ApplicationWorkflow::class);
        $application = $this->submitApplication($applicant);
        $infoReason = 'Please confirm the solo cross-country hours.';
        $note = 'Solo cross-country was 6.2 hours, flown on 12 May.';

        $workflow->claim($application, $inspector);
        $workflow->decide(
            $application,
            $inspector,
            ApplicationStatus::InfoRequested,
            $infoReason,
        );

        $this->actingAs($applicant)
            ->post(route('applications.resubmit', $application), ['note' => $note]);

        $historyCount = $application->fresh()->statusChanges()->count();

        $this->actingAs($inspector)
            ->get(route('review.show', $application))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('review/show')
                ->has('history', $historyCount)
                ->where('history', fn ($history) => collect($history)->contains(
                    fn ($item) => $item['reason'] === $infoReason,
                ))
                ->where('history', fn ($history) => collect($history)->contains(
                    fn ($item) => $item['reason'] === $note,
                )));
    }

    public function test_decide_from_info_requested_still_throws(): void
    {
        [$application, $inspector] = $this->requestInformation();

        $this->expectException(InvalidTransition::class);

        app(ApplicationWorkflow::class)->decide(
            $application->fresh(),
            $inspector,
            ApplicationStatus::Approved,
            'Trying to decide a file that is waiting on the applicant.',
        );
    }

    /** @return array{0: Application, 1: User} */
    private function requestInformation(): array
    {
        $applicant = User::factory()->applicant()->create();
        $inspector = User::factory()->inspector()->create();
        $workflow = app(ApplicationWorkflow::class);
        $application = $this->submitApplication($applicant);

        $workflow->claim($application, $inspector);
        $workflow->decide(
            $application,
            $inspector,
            ApplicationStatus::InfoRequested,
            'Please confirm the solo cross-country hours.',
        );

        return [$application->fresh(), $inspector];
    }
}
