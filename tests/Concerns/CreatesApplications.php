<?php

namespace Tests\Concerns;

use App\Enums\DocumentType;
use App\Models\Application;
use App\Models\User;
use App\Services\Workflow\ApplicationWorkflow;

/**
 * Builds a licence application the same way the form does: ApplicationWorkflow::submit.
 * Document rows are inserted directly (a fake path is enough). Offline checks read
 * known_fields, so the tests do not need a real scan of the file.
 */
trait CreatesApplications
{
    /**
     * @param  array<string, mixed>  $declared
     * @param  array<string, array<string, mixed>>  $documents  known_fields keyed by document type
     */
    protected function submitApplication(?User $applicant = null, array $declared = [], array $documents = []): Application
    {
        $applicant ??= User::factory()->applicant()->create();
        $declared = array_merge($this->validDeclared(), $declared);

        $application = app(ApplicationWorkflow::class)->submit($applicant, $declared, []);

        foreach ($documents as $type => $knownFields) {
            $application->documents()->create([
                'type' => DocumentType::from($type),
                'original_name' => $type.'.png',
                'path' => 'applications/'.$application->reference.'/'.$type.'.png',
                'mime' => 'image/png',
                'size' => 128,
                'sha256' => hash('sha256', $type.$application->reference),
                'known_fields' => $knownFields,
            ]);
        }

        return $application->fresh(['documents']);
    }

    /** A valid adult PPL(A) applicant: 52 h total, 12 h solo, 6 h cross-country, class 2. */
    protected function validDeclared(): array
    {
        return [
            'full_name' => 'Amina Wanjiru Kariuki',
            'date_of_birth' => '1998-03-14',
            'nationality' => 'Kenyan',
            'national_id' => '33445566',
            'declared_total_hours' => 52,
            'declared_pic_hours' => 18,
            'declared_solo_hours' => 12,
            'declared_cross_country_hours' => 6,
            'medical_class' => 2,
        ];
    }

    /**
     * Known fields that agree with $declared, so a clean file has nothing to flag.
     *
     * @param  array<string, mixed>  $declared
     * @param  array<string, array<string, mixed>>  $overrides  per document type
     * @return array<string, array<string, mixed>>
     */
    protected function matchingDocuments(array $declared, array $overrides = []): array
    {
        $documents = [
            DocumentType::MedicalCertificate->value => [
                'holder_name' => $declared['full_name'],
                'date_of_birth' => $declared['date_of_birth'],
                'medical_class' => $declared['medical_class'],
                'exam_date' => now()->subMonths(2)->toDateString(),
                'valid_until' => now()->addYear()->toDateString(),
            ],
            DocumentType::Logbook->value => [
                'holder_name' => $declared['full_name'],
                'total_hours' => $declared['declared_total_hours'],
                'pic_hours' => $declared['declared_pic_hours'],
                'solo_hours' => $declared['declared_solo_hours'],
                'cross_country_hours' => $declared['declared_cross_country_hours'],
            ],
            DocumentType::IdentityDocument->value => [
                'full_name' => $declared['full_name'],
                'date_of_birth' => $declared['date_of_birth'],
                'id_number' => $declared['national_id'],
            ],
        ];

        foreach ($overrides as $type => $fields) {
            $documents[$type] = array_merge($documents[$type], $fields);
        }

        return $documents;
    }
}
