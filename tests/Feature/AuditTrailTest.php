<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\DocumentType;
use App\Enums\LicenceType;
use App\Jobs\RunComplianceCheck;
use App\Models\AuditEvent;
use App\Models\User;
use App\Services\Audit\AuditLog;
use App\Services\Compliance\ComplianceCheck;
use App\Services\Workflow\ApplicationWorkflow;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    public function test_canonical_json_distinguishes_empty_array_and_object(): void
    {
        $audit = app(AuditLog::class);
        $actor = User::factory()->create();

        $first = $audit->record('test.shape', $actor, $actor, ['shape' => []]);
        $second = $audit->record('test.shape', $actor, $actor, ['shape' => (object) []]);

        $this->assertNotSame($first->hash, $second->hash);
        $this->assertNull($audit->verify());
    }

    public function test_deleting_a_user_with_audit_events_is_blocked(): void
    {
        $audit = app(AuditLog::class);
        $actor = User::factory()->inspector()->create();

        $audit->record('test.actor', $actor, $actor, ['reference' => 'PEL-2026-00001']);

        $this->expectException(QueryException::class);
        $actor->delete();
    }

    public function test_findings_are_not_saved_when_check_completed_audit_fails(): void
    {
        config(['avco.llm.offline' => true]);

        $workflow = app(ApplicationWorkflow::class);
        $applicant = User::factory()->applicant()->create();
        $application = $workflow->submit($applicant, ['full_name' => 'Jane Doe'], [], LicenceType::PplA);

        $audit = $this->mock(AuditLog::class)->makePartial();
        $audit->shouldReceive('record')
            ->withArgs(fn (string $action) => $action === 'check.completed')
            ->andThrow(new RuntimeException('audit unavailable'));
        $this->app->instance(AuditLog::class, $audit);

        try {
            app(ComplianceCheck::class)->run($application->fresh());
            $this->fail('Expected RuntimeException from audit failure.');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }

        $application->refresh();
        $this->assertSame(0, $application->findings()->count());
        $this->assertNull($application->last_check_run_id);
    }

    public function test_numeric_looking_payload_keys_survive_the_jsonb_round_trip(): void
    {
        $subject = User::factory()->create();
        app(AuditLog::class)->record('test.keys', $subject, $subject, ['10' => 'a', '9' => 'b', '1e1' => 'c', 'x' => ['2' => 1, '10' => 2]]);

        $this->assertNull(app(AuditLog::class)->verify());
    }

    public function test_each_event_stores_the_previous_hash(): void
    {
        $audit = app(AuditLog::class);
        $actor = User::factory()->inspector()->create();

        $first = $audit->record('test.first', $actor, $actor, ['reference' => 'PEL-2026-00001']);
        $second = $audit->record('test.second', $actor, $actor, ['reference' => 'PEL-2026-00001']);
        $third = $audit->record('test.third', null, $actor, ['reference' => 'PEL-2026-00001']);

        $this->assertSame(1, $first->sequence);
        $this->assertSame(2, $second->sequence);
        $this->assertSame(3, $third->sequence);

        $this->assertSame(str_repeat('0', 64), $first->prev_hash);
        $this->assertSame($first->hash, $second->prev_hash);
        $this->assertSame($second->hash, $third->prev_hash);

        $this->assertSame(64, strlen($first->hash));
        $this->assertNotSame($first->hash, $second->hash);
        $this->assertNotSame($second->hash, $third->hash);
    }

    public function test_verify_returns_null_when_the_chain_is_intact(): void
    {
        $audit = app(AuditLog::class);
        $actor = User::factory()->inspector()->create();

        $this->assertNull($audit->verify());

        $audit->record('test.one', $actor, $actor, [
            'z_key' => 'last',
            'reference' => 'PEL-2026-00001',
            'a_key' => 42,
        ]);

        Carbon::setTestNow(Carbon::parse('2026-12-11 08:00:00', 'UTC'));
        try {
            $audit->record('test.two', null, $actor, [
                'reference' => 'PEL-2026-00002',
                'note' => null,
            ]);
        } finally {
            Carbon::setTestNow();
        }

        $this->assertNull($audit->verify());
    }

    public function test_verify_returns_the_tampered_sequence(): void
    {
        $audit = app(AuditLog::class);
        $actor = User::factory()->inspector()->create();

        $audit->record('test.one', $actor, $actor, ['reference' => 'PEL-2026-00001']);
        $audit->record('test.two', $actor, $actor, ['reference' => 'PEL-2026-00002']);
        $audit->record('test.three', $actor, $actor, ['reference' => 'PEL-2026-00003']);

        DB::unprepared('ALTER TABLE audit_events DISABLE TRIGGER audit_events_append_only');
        try {
            DB::table('audit_events')
                ->where('sequence', 2)
                ->update(['payload' => json_encode(['reference' => 'PEL-2026-99999'])]);
        } finally {
            DB::unprepared('ALTER TABLE audit_events ENABLE TRIGGER audit_events_append_only');
        }

        $this->assertSame(2, $audit->verify());
    }

    public function test_model_update_and_delete_throw(): void
    {
        $audit = app(AuditLog::class);
        $actor = User::factory()->inspector()->create();
        $event = $audit->record('test.immutable', $actor, $actor, ['reference' => 'PEL-2026-00001']);

        try {
            $event->update(['action' => 'test.mutated']);
            $this->fail('Expected RuntimeException on AuditEvent update.');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }

        try {
            $event->delete();
            $this->fail('Expected RuntimeException on AuditEvent delete.');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_trigger_rejects_raw_update(): void
    {
        $audit = app(AuditLog::class);
        $actor = User::factory()->inspector()->create();
        $event = $audit->record('test.trigger', $actor, $actor, ['reference' => 'PEL-2026-00001']);

        $this->expectException(QueryException::class);

        // Savepoint keeps RefreshDatabase's outer Postgres transaction usable after the trigger aborts.
        DB::transaction(function () use ($event) {
            DB::table('audit_events')
                ->where('id', $event->id)
                ->update(['action' => 'test.mutated']);
        });
    }

    public function test_workflow_submit_claim_decide_resubmit_write_events(): void
    {
        Queue::fake();

        $workflow = app(ApplicationWorkflow::class);
        $applicant = User::factory()->applicant()->create();
        $inspector = User::factory()->inspector()->create();

        $application = $workflow->submit($applicant, ['full_name' => 'Jane Doe'], [], LicenceType::PplA);
        $workflow->claim($application, $inspector);
        $workflow->decide(
            $application,
            $inspector,
            ApplicationStatus::InfoRequested,
            'Please provide clarification on solo cross-country hours.',
        );
        $workflow->resubmit($application, $applicant, 'Clarified logbook page 14.');

        $events = AuditEvent::query()->orderBy('sequence')->get();

        $this->assertSame([
            'application.submitted',
            'application.claimed',
            'application.decided',
            'application.resubmitted',
        ], $events->pluck('action')->all());

        foreach ($events as $event) {
            $this->assertSame($application->reference, $event->payload['reference']);
        }

        $this->assertSame(LicenceType::PplA->value, $events[0]->payload['licence_type']);
        $this->assertSame(ApplicationStatus::InfoRequested->value, $events[2]->payload['to']);
        // Free text can hold personal data and the log can never be edited, so it stays out.
        $this->assertArrayNotHasKey('reason', $events[2]->payload);
        $this->assertArrayNotHasKey('note', $events[3]->payload);
        $this->assertNull(app(AuditLog::class)->verify());
    }

    public function test_compliance_check_completion_writes_check_completed(): void
    {
        config(['avco.llm.offline' => true]);

        $workflow = app(ApplicationWorkflow::class);
        $applicant = User::factory()->applicant()->create();
        $application = $workflow->submit($applicant, ['full_name' => 'Jane Doe'], [], LicenceType::PplA);

        RunComplianceCheck::dispatchSync($application->id);

        $application->refresh();
        $event = AuditEvent::query()->where('action', 'check.completed')->first();

        $this->assertNotNull($event);
        $this->assertNull($event->actor_id);
        $this->assertSame($application->reference, $event->payload['reference']);
        $this->assertSame($application->last_check_run_id, $event->payload['check_run_id']);
        $this->assertNull(app(AuditLog::class)->verify());
    }

    public function test_document_show_writes_document_viewed(): void
    {
        Storage::fake('local');

        $workflow = app(ApplicationWorkflow::class);
        $applicant = User::factory()->applicant()->create();
        $inspector = User::factory()->inspector()->create();

        $application = $workflow->submit($applicant, ['full_name' => 'Jane Doe'], [], LicenceType::PplA);
        $file = UploadedFile::fake()->create('medical.pdf', 10, 'application/pdf');
        $document = $workflow->storeDocument($application, DocumentType::cases()[0], $file);

        $this->actingAs($inspector)
            ->get(route('documents.show', $document))
            ->assertOk();

        $event = AuditEvent::query()->where('action', 'document.access_requested')->first();

        $this->assertNotNull($event);
        $this->assertSame($inspector->id, $event->actor_id);
        $this->assertSame($document->id, $event->subject_id);
        $this->assertSame($application->reference, $event->payload['reference']);

        // A 404 for a missing file must not write a document.access_requested event.
        Storage::disk('local')->delete($document->path);

        $this->actingAs($inspector)
            ->get(route('documents.show', $document))
            ->assertNotFound();

        $this->assertSame(1, AuditEvent::query()->where('action', 'document.access_requested')->count());
        $this->assertNull(app(AuditLog::class)->verify());
    }

    public function test_applicant_receives_403_on_audit(): void
    {
        $applicant = User::factory()->applicant()->create();
        $inspector = User::factory()->inspector()->create();

        $this->actingAs($applicant)
            ->get(route('audit.index'))
            ->assertForbidden();

        $this->actingAs($inspector)
            ->get(route('audit.index'))
            ->assertOk();
    }

    public function test_audit_verify_command_exits_zero_or_one(): void
    {
        $audit = app(AuditLog::class);
        $actor = User::factory()->inspector()->create();

        $audit->record('test.one', $actor, $actor, ['reference' => 'PEL-2026-00001']);
        $audit->record('test.two', $actor, $actor, ['reference' => 'PEL-2026-00002']);

        $this->artisan('avco:audit-verify')
            ->expectsOutput('Chain verified')
            ->assertExitCode(0);

        DB::unprepared('ALTER TABLE audit_events DISABLE TRIGGER audit_events_append_only');
        try {
            DB::table('audit_events')
                ->where('sequence', 2)
                ->update(['payload' => json_encode(['reference' => 'PEL-2026-99999'])]);
        } finally {
            DB::unprepared('ALTER TABLE audit_events ENABLE TRIGGER audit_events_append_only');
        }

        $this->artisan('avco:audit-verify')
            ->expectsOutput('Broken at #2')
            ->assertExitCode(1);
    }
}
