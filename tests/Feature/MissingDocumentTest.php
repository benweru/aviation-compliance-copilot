<?php

namespace Tests\Feature;

use App\Enums\DocumentType;
use App\Models\Application;
use App\Models\User;
use App\Services\Compliance\ComplianceCheck;
use App\Services\Demo\SyntheticDocumentFactory;
use App\Services\Workflow\ApplicationWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesApplications;
use Tests\TestCase;

class MissingDocumentTest extends TestCase
{
    use CreatesApplications, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->ingestRegulations();
    }

    public function test_a_missing_file_returns_404_for_the_owner_and_403_for_another_applicant(): void
    {
        $owner = User::factory()->applicant()->create();
        $other = User::factory()->applicant()->create();
        $application = $this->submitWithRealPng($owner);
        $document = $application->documents->first();

        $this->actingAs($other)
            ->get(route('documents.show', $document))
            ->assertForbidden();

        Storage::disk('local')->delete($document->path);
        $document->blob()->delete();

        $this->actingAs($owner)
            ->get(route('documents.show', $document))
            ->assertNotFound();
    }

    public function test_compliance_check_still_uses_known_fields_when_pngs_are_gone(): void
    {
        $declared = $this->validDeclared();
        $application = $this->submitWithRealPng(
            User::factory()->applicant()->create(),
            $declared,
            ['medical_certificate' => ['valid_until' => now()->subDays(10)->toDateString()]],
        );

        foreach ($application->documents as $document) {
            Storage::disk('local')->delete($document->path);
            $this->assertFalse(Storage::disk('local')->exists($document->path));
        }

        $result = app(ComplianceCheck::class)->run($application->fresh(['documents']));
        $application = $application->fresh();

        $this->assertSame('offline', $result['ai_mode']);
        $this->assertNotEmpty($application->findings);
        $this->assertTrue($application->findings->contains(
            fn ($finding) => $finding->source === 'rule' && $finding->rule_code === 'medical.expired',
        ));
    }

    public function test_restore_demo_files_redraws_missing_known_field_documents_only(): void
    {
        $owner = User::factory()->applicant()->create();
        $application = $this->submitWithRealPng($owner);
        $missing = $application->documents->firstWhere('type', DocumentType::MedicalCertificate);
        $kept = $application->documents->firstWhere('type', DocumentType::Logbook);
        $orphan = $application->documents()->create([
            'type' => DocumentType::IdentityDocument,
            'original_name' => 'orphan.png',
            'path' => 'applications/'.$application->reference.'/orphan.png',
            'mime' => 'image/png',
            'size' => 32,
            'sha256' => hash('sha256', 'orphan'),
            'known_fields' => null,
        ]);

        Storage::disk('local')->delete($missing->path);
        $missing->blob()->delete();
        $this->assertFalse(Storage::disk('local')->exists($missing->path));
        $this->assertTrue(Storage::disk('local')->exists($kept->path));
        $this->assertFalse(Storage::disk('local')->exists($orphan->path));

        $this->artisan('avco:restore-demo-files')->assertSuccessful();

        $this->assertTrue(Storage::disk('local')->exists($missing->path));
        $this->assertTrue(Storage::disk('local')->exists($kept->path));
        $this->assertFalse(Storage::disk('local')->exists($orphan->path));
        $this->assertSame(1, Application::count());

        $before = Storage::disk('local')->get($missing->path);
        $this->artisan('avco:restore-demo-files')->assertSuccessful();
        $this->assertSame($before, Storage::disk('local')->get($missing->path));
    }

    /**
     * @param  array<string, mixed>  $declared
     * @param  array<string, array<string, mixed>>  $overrides
     */
    private function submitWithRealPng(?User $owner = null, array $declared = [], array $overrides = []): Application
    {
        $owner ??= User::factory()->applicant()->create();
        $declared = array_merge($this->validDeclared(), $declared);
        $known = $this->matchingDocuments($declared, $overrides);
        $docs = app(SyntheticDocumentFactory::class);
        $workflow = app(ApplicationWorkflow::class);

        $application = $workflow->submit($owner, $declared, []);

        $pngs = [
            DocumentType::MedicalCertificate->value => $docs->medicalCertificate($known['medical_certificate']),
            DocumentType::Logbook->value => $docs->logbookPage([
                ...$known['logbook'],
                'flights' => [[
                    'date' => now()->subDays(30)->toDateString(),
                    'aircraft' => '5Y-AVC C172',
                    'route' => 'HKNW-HKNW',
                    'dual' => 1.0,
                    'solo' => 0,
                    'pic' => 0,
                    'xc' => 0,
                ]],
            ]),
        ];

        foreach ($pngs as $type => $png) {
            $tmp = tempnam(sys_get_temp_dir(), 'avco').'.png';
            file_put_contents($tmp, $png);
            $file = new UploadedFile($tmp, $type.'.png', 'image/png', null, true);
            $workflow->storeDocument($application, DocumentType::from($type), $file, $known[$type]);
            @unlink($tmp);
        }

        return $application->fresh(['documents']);
    }
}
