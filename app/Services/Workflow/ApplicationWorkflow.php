<?php

namespace App\Services\Workflow;

use App\Enums\ApplicationStatus;
use App\Enums\DocumentType;
use App\Enums\LicenceType;
use App\Exceptions\InvalidTransition;
use App\Jobs\RunComplianceCheck;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\User;
use App\Services\Audit\AuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The only place that changes an application's status. Controllers check
 * permissions (policies); this class checks the workflow rules.
 */
class ApplicationWorkflow
{
    public function __construct(private AuditLog $audit) {}

    /**
     * @param  array<string, mixed>  $declared  validated form fields
     * @param  array<string, UploadedFile>  $files  keyed by DocumentType value
     */
    public function submit(User $applicant, array $declared, array $files, LicenceType $type = LicenceType::PplA): Application
    {
        return DB::transaction(function () use ($applicant, $declared, $files, $type) {
            $application = Application::create([
                'reference' => $this->nextReference(),
                'applicant_id' => $applicant->id,
                'licence_type' => $type,
                'status' => ApplicationStatus::Submitted,
                'declared' => $declared,
                'submitted_at' => now(),
            ]);

            foreach ($files as $type => $file) {
                $this->storeDocument($application, DocumentType::from($type), $file);
            }

            $application->statusChanges()->create([
                'from_status' => null,
                'to_status' => ApplicationStatus::Submitted,
                'actor_id' => $applicant->id,
            ]);

            $this->audit->record('application.submitted', $applicant, $application, [
                'reference' => $application->reference,
                'licence_type' => $application->licence_type->value,
            ]);

            return $application;
        });
    }

    public function storeDocument(Application $application, DocumentType $type, UploadedFile $file, ?array $knownFields = null): ApplicationDocument
    {
        // Random file name: the user's file name is never used as a path.
        $path = $file->storeAs(
            'applications/'.$application->reference,
            Str::random(32).'.'.$file->guessExtension(),
            'local',
        );

        $document = $application->documents()->create([
            'type' => $type,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
            'path' => $path,
            'mime' => $file->getMimeType(),
            'size' => $file->getSize(),
            'sha256' => hash_file('sha256', Storage::disk('local')->path($path)),
            'known_fields' => $knownFields,
        ]);

        $document->storeBlob((string) file_get_contents(Storage::disk('local')->path($path)));

        return $document;
    }

    public function claim(Application $application, User $inspector): Application
    {
        return DB::transaction(function () use ($application, $inspector) {
            $this->lockInto($application);

            if ($application->inspector_id !== null && (int) $application->inspector_id !== (int) $inspector->id) {
                throw InvalidTransition::between($application->status, ApplicationStatus::UnderReview);
            }

            $application->forceFill(['inspector_id' => $inspector->id, 'claimed_at' => now()]);
            $this->transition($application, ApplicationStatus::UnderReview, $inspector);

            $this->audit->record('application.claimed', $inspector, $application, [
                'reference' => $application->reference,
            ]);

            return $application;
        });
    }

    /**
     * Claims the oldest waiting application. The row lock means two inspectors
     * clicking at the same moment can never get the same application.
     * Nested claim() opens a savepoint; the SELECT … FOR UPDATE still holds
     * until this outer transaction commits.
     */
    public function claimNext(User $inspector): ?Application
    {
        return DB::transaction(function () use ($inspector) {
            $next = Application::query()
                ->where('status', ApplicationStatus::Submitted)
                ->whereNull('inspector_id')
                ->orderBy('submitted_at')
                ->lockForUpdate()
                ->first();

            return $next ? $this->claim($next, $inspector) : null;
        });
    }

    public function decide(Application $application, User $inspector, ApplicationStatus $decision, string $reason): Application
    {
        if (! in_array($decision, [ApplicationStatus::Approved, ApplicationStatus::Rejected, ApplicationStatus::InfoRequested], true)) {
            throw new InvalidArgumentException('A decision must be approve, reject or request more information.');
        }
        if (mb_strlen(trim($reason)) < 10) {
            throw new InvalidArgumentException('A decision needs a reason of at least 10 characters.');
        }

        return DB::transaction(function () use ($application, $inspector, $decision, $reason) {
            $this->lockInto($application);

            $application->forceFill([
                'decision_reason' => trim($reason),
                'decided_at' => $decision->isFinal() ? now() : null,
            ]);
            $this->transition($application, $decision, $inspector, trim($reason));

            $this->audit->record('application.decided', $inspector, $application, [
                'reference' => $application->reference,
                'to' => $decision->value,
            ]);

            return $application;
        });
    }

    /** The applicant answers a request for information. Notes only: no replacement upload. */
    public function resubmit(Application $application, User $applicant, ?string $note = null): Application
    {
        $note = $note !== null ? trim($note) : null;
        if ($note === '') {
            $note = null;
        }

        $application = DB::transaction(function () use ($application, $applicant, $note) {
            $this->lockInto($application);

            // The policy already checked this; repeat it on the locked row so the service is safe on its own.
            if ((int) $application->applicant_id !== (int) $applicant->id) {
                throw new AuthorizationException('Only the applicant can resubmit this application.');
            }

            // claimNext only picks a row that no inspector still holds.
            $application->forceFill([
                'inspector_id' => null,
                'claimed_at' => null,
                'decided_at' => null,
                'decision_reason' => null,
                'last_check_run_id' => null,
                'checked_at' => null,
                'ai_mode' => null,
                'check_revision' => $application->check_revision + 1,
            ]);
            $this->transition($application, ApplicationStatus::Submitted, $applicant, $note);

            $this->audit->record('application.resubmitted', $applicant, $application, [
                'reference' => $application->reference,
            ]);

            return $application;
        });

        RunComplianceCheck::dispatch($application->id)->afterCommit()->afterResponse();

        return $application;
    }

    /** The applicant withdraws before a final decision. */
    public function withdraw(Application $application, User $applicant, ?string $reason = null): Application
    {
        $reason = $reason !== null ? trim($reason) : null;
        if ($reason === '') {
            $reason = null;
        }

        return DB::transaction(function () use ($application, $applicant, $reason) {
            $this->lockInto($application);

            if ((int) $application->applicant_id !== (int) $applicant->id) {
                throw new AuthorizationException('Only the applicant can withdraw this application.');
            }

            // Bumping check_revision makes any in-flight compliance job discard its result.
            $application->forceFill([
                'inspector_id' => null,
                'claimed_at' => null,
                'check_revision' => $application->check_revision + 1,
            ]);
            $this->transition($application, ApplicationStatus::Withdrawn, $applicant, $reason);

            $this->audit->record('application.withdrawn', $applicant, $application, [
                'reference' => $application->reference,
            ]);

            return $application;
        });
    }

    private function transition(Application $application, ApplicationStatus $to, User $actor, ?string $reason = null): void
    {
        $from = $application->status;
        if (! $from->canTransitionTo($to)) {
            throw InvalidTransition::between($from, $to);
        }

        $application->status = $to;
        $application->save();

        $application->statusChanges()->create([
            'from_status' => $from,
            'to_status' => $to,
            'actor_id' => $actor->id,
            'reason' => $reason,
        ]);
    }

    /** Copy the locked row onto the caller's model so stale in-memory status cannot win. */
    private function lockInto(Application $application): void
    {
        $locked = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
        $application->setRawAttributes($locked->getAttributes());
        $application->syncOriginal();
    }

    /** Demo seeds start at 4801, not file 00001. Year lock stops two submits sharing a number. */
    private function nextReference(): string
    {
        $year = now()->year;
        DB::select('select pg_advisory_xact_lock(?)', [$year]);

        $last = Application::where('reference', 'like', "PEL-{$year}-%")->orderByDesc('reference')->value('reference');
        $number = $last ? ((int) substr($last, -5)) + 1 : 4801;

        return sprintf('PEL-%d-%05d', $year, $number);
    }
}
