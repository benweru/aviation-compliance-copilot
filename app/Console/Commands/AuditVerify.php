<?php

namespace App\Console\Commands;

use App\Services\Audit\AuditLog;
use Illuminate\Console\Command;

class AuditVerify extends Command
{
    protected $signature = 'avco:audit-verify';

    protected $description = 'Verify the integrity of the hash-chained audit trail';

    public function handle(AuditLog $audit): int
    {
        $broken = $audit->verify();

        if ($broken === null) {
            $this->line('Chain verified');

            return self::SUCCESS;
        }

        $this->line("Broken at #{$broken}");

        return self::FAILURE;
    }
}
