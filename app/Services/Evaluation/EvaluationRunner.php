<?php

namespace App\Services\Evaluation;

use App\Enums\DocumentType;
use App\Enums\Role;
use App\Models\User;
use App\Services\Compliance\ComplianceCheck;
use App\Services\LlmGateway;
use App\Services\Workflow\ApplicationWorkflow;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Runs every case in the PPL(A) evaluation dataset inside a rolled-back
 * transaction so no synthetic rows or files are left behind.
 */
class EvaluationRunner
{
    /** Minimal valid 1x1 transparent PNG. */
    private const ONE_PIXEL_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    public function __construct(
        private ApplicationWorkflow $workflow,
        private ComplianceCheck $check,
        private LlmGateway $gateway,
    ) {}

    /** @return list<array<string, mixed>> */
    public static function cases(): array
    {
        return require database_path('evals/ppl_a_cases.php');
    }

    /**
     * @return array{
     *     mode: string,
     *     results: list<array{
     *         id: string,
     *         injection: bool,
     *         expected: list<array{code: string, clause_ref: string}>,
     *         produced: list<array{code: ?string, clause_ref: ?string, verified: bool}>,
     *         status_before: string,
     *         status_after: string,
     *     }>,
     * }
     */
    public function run(): array
    {
        $previousTestNow = Carbon::getTestNow();
        $previousOffline = config('avco.llm.offline');
        $previousRoot = config('filesystems.disks.local.root');

        // Eval files go to their own temporary folder, so they can never touch real uploads.
        $evalRoot = sys_get_temp_dir().'/avco-eval-'.bin2hex(random_bytes(6));
        config(['avco.llm.offline' => true, 'filesystems.disks.local.root' => $evalRoot]);
        Storage::forgetDisk('local');

        $results = [];

        try {
            // Evaluation must be deterministic and must never call a model.
            if ($this->gateway->isOnline()) {
                throw new \RuntimeException('Evaluation must run with the AI offline.');
            }
            $mode = 'offline';

            foreach (self::cases() as $case) {
                $results[] = $this->runCase($case);
            }

            return [
                'mode' => $mode,
                'results' => $results,
            ];
        } finally {
            config(['avco.llm.offline' => $previousOffline, 'filesystems.disks.local.root' => $previousRoot]);
            Storage::forgetDisk('local');
            File::deleteDirectory($evalRoot);
            Carbon::setTestNow($previousTestNow);
        }
    }

    /** @param  array<string, mixed>  $case */
    private function runCase(array $case): array
    {
        // Save transaction depth so rollback never drops RefreshDatabase's outer transaction.
        $level = DB::transactionLevel();
        $previousTestNow = Carbon::getTestNow();

        try {
            DB::beginTransaction();

            // No factory here: Faker is a dev dependency and avco:eval must also run in production.
            $applicant = User::create([
                'name' => 'Eval Applicant',
                'email' => 'eval-'.Str::lower(Str::random(10)).'@eval.invalid',
                'password' => Hash::make(Str::random(20)),
                'role' => Role::Applicant,
            ]);
            Carbon::setTestNow(Carbon::parse($case['submitted_at']));

            $application = $this->workflow->submit($applicant, $case['declared'], []);

            $pngBytes = base64_decode(self::ONE_PIXEL_PNG);
            foreach ($case['documents'] as $type => $knownFields) {
                $file = UploadedFile::fake()->createWithContent("{$type}.png", $pngBytes);
                $this->workflow->storeDocument($application, DocumentType::from($type), $file, $knownFields);
            }

            $statusBefore = $application->status->value;
            $this->check->run($application->fresh());

            $fresh = $application->fresh();
            $statusAfter = $fresh->status->value;

            $produced = $fresh->latestFindings()->get()
                ->map(fn ($finding) => [
                    'code' => $finding->rule_code,
                    'clause_ref' => $finding->clause_ref,
                    'verified' => (bool) $finding->verified,
                ])
                ->values()
                ->all();

            return [
                'id' => $case['id'],
                'injection' => (bool) ($case['injection'] ?? false),
                'expected' => $case['expected'],
                'produced' => $produced,
                'status_before' => $statusBefore,
                'status_after' => $statusAfter,
            ];
        } finally {
            while (DB::transactionLevel() > $level) {
                DB::rollBack();
            }

            Carbon::setTestNow($previousTestNow);
        }
    }
}
