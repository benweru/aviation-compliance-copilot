<?php

namespace App\Jobs;

use App\Models\Application;
use App\Services\Compliance\ComplianceCheck;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Runs the compliance pre-check on the database queue (or straight away with dispatchSync). */
class RunComplianceCheck implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $applicationId) {}

    public function backoff(): array
    {
        return [5, 30, 120];
    }

    public function handle(ComplianceCheck $check): void
    {
        $application = Application::find($this->applicationId);
        if ($application) {
            $check->run($application);
        }
    }
}
