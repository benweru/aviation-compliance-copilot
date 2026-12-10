<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Models\User;
use App\Services\Workflow\ApplicationWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesApplications;
use Tests\TestCase;

class ApplicationPolicyTest extends TestCase
{
    use CreatesApplications, RefreshDatabase;

    public function test_an_applicant_cannot_open_another_applicants_file_or_the_queue(): void
    {
        $owner = User::factory()->applicant()->create();
        $other = User::factory()->applicant()->create();
        $mine = $this->submitApplication($owner);
        $theirs = $this->submitApplication($other, documents: [
            'medical_certificate' => ['holder_name' => 'Faith Njeri Mwangi'],
        ]);
        $document = $theirs->documents->first();

        $this->actingAs($owner)->get(route('applications.show', $theirs))->assertForbidden();
        $this->actingAs($owner)->get(route('documents.show', $document))->assertForbidden();
        $this->actingAs($owner)->get(route('review.show', $theirs))->assertForbidden();
        $this->actingAs($owner)->get(route('queue.index'))->assertForbidden();
        $this->actingAs($owner)->post(route('queue.claim-next'))->assertForbidden();
        $this->actingAs($owner)->post(route('review.claim', $theirs))->assertForbidden();
        $this->actingAs($owner)->post(route('review.decide', $theirs), [
            'decision' => 'approved',
            'reason' => 'Applicants must not record a decision.',
        ])->assertForbidden();

        $this->actingAs($owner)
            ->get(route('applications.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('applications/index')
                ->has('applications.data', 1)
                ->where('applications.data.0.reference', $mine->reference));
    }

    public function test_an_applicant_can_view_their_own_application(): void
    {
        $owner = User::factory()->applicant()->create();
        $mine = $this->submitApplication($owner);

        $this->actingAs($owner)
            ->get(route('applications.show', $mine))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('applications/show'));
    }

    public function test_an_inspector_can_view_the_queue_and_any_review(): void
    {
        $inspector = User::factory()->inspector()->create();
        $application = $this->submitApplication();

        $this->actingAs($inspector)
            ->get(route('queue.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('queue/index'));

        $this->actingAs($inspector)
            ->get(route('review.show', $application))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('review/show'));
    }

    public function test_only_the_claimer_or_an_admin_can_decide(): void
    {
        $claimer = User::factory()->inspector()->create();
        $bystander = User::factory()->inspector()->create();
        $admin = User::factory()->admin()->create();
        $application = $this->submitApplication();

        app(ApplicationWorkflow::class)->claim($application, $claimer);

        $payload = [
            'decision' => 'approved',
            'reason' => 'All PPL(A) requirements are met.',
        ];

        $this->actingAs($bystander)
            ->post(route('review.decide', $application), $payload)
            ->assertForbidden();

        $this->assertSame(ApplicationStatus::UnderReview, $application->fresh()->status);

        $this->actingAs($admin)
            ->post(route('review.decide', $application), $payload)
            ->assertRedirect(route('queue.index'));

        $this->assertSame(ApplicationStatus::Approved, $application->fresh()->status);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $application = $this->submitApplication(documents: [
            'medical_certificate' => ['holder_name' => 'Amina Wanjiru Kariuki'],
        ]);
        $document = $application->documents->first();

        $this->get(route('applications.index'))->assertRedirect(route('login'));
        $this->get(route('applications.show', $application))->assertRedirect(route('login'));
        $this->get(route('documents.show', $document))->assertRedirect(route('login'));
        $this->get(route('queue.index'))->assertRedirect(route('login'));
        $this->post(route('queue.claim-next'))->assertRedirect(route('login'));
        $this->get(route('review.show', $application))->assertRedirect(route('login'));
        $this->post(route('review.claim', $application))->assertRedirect(route('login'));
        $this->post(route('review.decide', $application))->assertRedirect(route('login'));
    }
}
