<?php

namespace Database\Seeders;

use App\Enums\ApplicationStatus;
use App\Enums\DocumentType;
use App\Models\Application;
use App\Models\User;
use App\Services\Compliance\ComplianceCheck;
use App\Services\Demo\SyntheticDocumentFactory;
use App\Services\LlmGateway;
use App\Services\Workflow\ApplicationWorkflow;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Eight fully synthetic PPL(A) applications in mixed states.
 * Several have planted defects so the rule checks have something to find.
 * No real person or client data is used anywhere.
 */
class DemoApplicationsSeeder extends Seeder
{
    public function run(ApplicationWorkflow $workflow, SyntheticDocumentFactory $docs, ComplianceCheck $check, LlmGateway $gateway): void
    {
        // Each pilot owns their own application: applicant@ (Brian), applicant2@ (Faith), applicant3@..applicant8@.
        $owner = fn (string $email): User => User::where('email', $email)->firstOrFail();
        $brian = $owner('applicant@avco.test');
        $faith = $owner('applicant2@avco.test');
        $inspector = User::where('email', 'inspector@avco.test')->firstOrFail();

        // Re-runnable: start from a clean set of demo applications (clauses are kept).
        Application::query()->delete();
        Storage::disk('local')->deleteDirectory('applications');

        $cases = [
            // 1. Clean application.
            ['owner' => $brian, 'name' => 'Brian Otieno Omondi', 'dob' => '2002-04-18', 'days_ago' => 6,
                'total' => 52.4, 'pic' => 18.0, 'solo' => 12.5, 'xc' => 6.2, 'class' => 2, 'valid_for_days' => 300],
            // 2. Planted defect: medical certificate expired before submission.
            ['owner' => $faith, 'name' => 'Faith Njeri Mwangi', 'dob' => '1999-09-02', 'days_ago' => 9,
                'total' => 47.0, 'pic' => 15.0, 'solo' => 11.0, 'xc' => 5.5, 'class' => 2, 'valid_for_days' => -12],
            // 3. Planted defect: applicant is 16 (minimum is 17).
            ['owner' => $owner('applicant3@avco.test'), 'name' => 'Hassan Ali Abdi', 'dob' => Carbon::now()->subYears(16)->subMonths(3)->toDateString(), 'days_ago' => 4,
                'total' => 44.0, 'pic' => 14.0, 'solo' => 10.5, 'xc' => 5.0, 'class' => 2, 'valid_for_days' => 200],
            // 4. Planted defects: 34 h in the logbook (minimum 40) and 45 h declared (mismatch). Under review.
            ['owner' => $owner('applicant4@avco.test'), 'name' => 'Lucy Chebet Kirui', 'dob' => '2000-01-23', 'days_ago' => 13,
                'total' => 34.0, 'declared_total' => 45.0, 'pic' => 9.0, 'solo' => 8.0, 'xc' => 3.5, 'class' => 2, 'valid_for_days' => 150,
                'status' => ApplicationStatus::UnderReview],
            // 5. Planted defect (minor): middle initial on the medical certificate. Under review.
            ['owner' => $owner('applicant5@avco.test'), 'name' => 'Peter Kamau Ndegwa', 'medical_name' => 'Peter K. Ndegwa', 'dob' => '1997-06-11', 'days_ago' => 7,
                'total' => 61.3, 'pic' => 22.0, 'solo' => 13.0, 'xc' => 7.0, 'class' => 2, 'valid_for_days' => 250,
                'status' => ApplicationStatus::UnderReview],
            // 6. Planted defect: Class 3 medical (PPL needs Class 2).
            ['owner' => $owner('applicant6@avco.test'), 'name' => 'Sharon Akinyi Odhiambo', 'dob' => '2001-11-30', 'days_ago' => 2,
                'total' => 49.5, 'pic' => 16.0, 'solo' => 10.0, 'xc' => 5.0, 'class' => 3, 'valid_for_days' => 320],
            // 7. Clean, approved.
            ['owner' => $owner('applicant7@avco.test'), 'name' => 'Kevin Mutua Musyoka', 'dob' => '1995-03-14', 'days_ago' => 14,
                'total' => 58.0, 'pic' => 20.0, 'solo' => 12.0, 'xc' => 6.0, 'class' => 2, 'valid_for_days' => 280,
                'status' => ApplicationStatus::Approved, 'reason' => 'All PPL(A) requirements met. Documents verified against the logbook and medical.'],
            // 8. Expired medical, rejected.
            ['owner' => $owner('applicant8@avco.test'), 'name' => 'Mercy Atieno Ouma', 'dob' => '1998-08-08', 'days_ago' => 12,
                'total' => 46.0, 'pic' => 15.5, 'solo' => 10.5, 'xc' => 5.5, 'class' => 2, 'valid_for_days' => -40,
                'status' => ApplicationStatus::Rejected, 'reason' => 'Class 2 medical expired before the application. Renew it and resubmit.'],
        ];

        foreach ($cases as $i => $case) {
            $application = $this->createApplication($workflow, $docs, $case, $i);

            $status = $case['status'] ?? ApplicationStatus::Submitted;
            if ($status !== ApplicationStatus::Submitted) {
                $workflow->claim($application, $inspector);
            }
            if ($status->isFinal()) {
                $workflow->decide($application, $inspector, $status, $case['reason']);
            }

            $check->run($application->fresh());

            if ($gateway->isOnline() && config('avco.llm.seed_pause') > 0) {
                sleep(config('avco.llm.seed_pause'));
            }
        }
    }

    private function createApplication(ApplicationWorkflow $workflow, SyntheticDocumentFactory $docs, array $c, int $i): Application
    {
        $submittedAt = now()->subDays($c['days_ago'])->setTime(9 + $i, 15);
        $nationalId = (string) (30000000 + $i * 1234567 % 9000000);

        $declared = [
            'full_name' => $c['name'],
            'date_of_birth' => $c['dob'],
            'nationality' => 'Kenyan',
            'national_id' => $nationalId,
            'declared_total_hours' => $c['declared_total'] ?? $c['total'],
            'declared_pic_hours' => $c['pic'],
            'declared_solo_hours' => $c['solo'],
            'declared_cross_country_hours' => $c['xc'],
            'medical_class' => $c['class'],
        ];

        Carbon::setTestNow($submittedAt);
        $application = $workflow->submit($c['owner'], $declared, []);
        Carbon::setTestNow();

        $medical = [
            'holder_name' => $c['medical_name'] ?? $c['name'],
            'date_of_birth' => $c['dob'],
            'medical_class' => $c['class'],
            'exam_date' => $submittedAt->copy()->subDays(365 - max(0, $c['valid_for_days']) + 30)->toDateString(),
            'valid_until' => $submittedAt->copy()->addDays($c['valid_for_days'])->toDateString(),
        ];
        $logbook = [
            'holder_name' => $c['name'],
            'total_hours' => $c['total'],
            'pic_hours' => $c['pic'],
            'solo_hours' => $c['solo'],
            'cross_country_hours' => $c['xc'],
        ];
        $identity = ['full_name' => $c['name'], 'date_of_birth' => $c['dob'], 'id_number' => $nationalId];

        $this->attach($workflow, $application, DocumentType::MedicalCertificate, $docs->medicalCertificate($medical), $medical);
        $this->attach($workflow, $application, DocumentType::Logbook,
            $docs->logbookPage([...$logbook, 'flights' => $this->flights($submittedAt)]), $logbook);
        $this->attach($workflow, $application, DocumentType::IdentityDocument,
            $docs->identityDocument([...$identity, 'nationality' => 'Kenyan']), $identity);

        return $application;
    }

    private function attach(ApplicationWorkflow $workflow, Application $application, DocumentType $type, string $png, array $known): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'avco').'.png';
        file_put_contents($tmp, $png);
        $file = new UploadedFile($tmp, $type->value.'.png', 'image/png', null, true);
        $workflow->storeDocument($application, $type, $file, $known);
        @unlink($tmp);
    }

    /** Twelve plausible training flights around Nairobi (synthetic). */
    private function flights(CarbonInterface $before): array
    {
        $routes = ['HKNW-HKNW', 'HKNW-HKNV', 'HKNW-HKNY', 'HKNW-HKML', 'HKNW-HKNW', 'HKNW-HKKS'];
        $aircraft = ['5Y-AVC', '5Y-NBT', '5Y-KQP'];
        $rows = [];
        for ($n = 0; $n < 12; $n++) {
            $solo = $n >= 6;
            $xc = ! str_ends_with($routes[$n % 6], 'HKNW-HKNW') && $solo;
            $rows[] = [
                'date' => $before->copy()->subDays(70 - $n * 5)->toDateString(),
                'aircraft' => $aircraft[$n % 3].' C172',
                'route' => $routes[$n % 6],
                'dual' => $solo ? 0 : 1.2,
                'solo' => $solo ? 1.1 : 0,
                'pic' => $solo ? 1.1 : 0,
                'xc' => $xc ? 1.1 : 0,
            ];
        }

        return $rows;
    }
}
