<?php

namespace App\Jobs;

use App\Models\Application;
use App\Services\Audit\AuditLog;
use App\Services\Compliance\ComplianceCheck;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Runs the compliance pre-check on the database queue (or straight away with dispatchSync). */
class RunComplianceCheck implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public int $applicationId) {}

    public function handle(ComplianceCheck $check, AuditLog $audit): void
    {
        $application = Application::find($this->applicationId);
        if ($application) {
            $check->run($application);
            $application->refresh();

            $audit->record('check.completed', null, $application, [
                'reference' => $application->reference,
                'check_run_id' => $application->last_check_run_id,
            ]);
        }
    }
}
