<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApplicationSubmissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_an_applicant_can_submit_with_private_hashed_files(): void
    {
        $applicant = User::factory()->applicant()->create();

        $response = $this->actingAs($applicant)->post(route('applications.store'), $this->payload());

        $application = Application::query()->sole();

        $response->assertRedirect(route('applications.show', $application));
        $this->assertSame($applicant->id, $application->applicant_id);
        $this->assertCount(2, $application->documents);

        foreach ($application->documents as $document) {
            $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $document->sha256);
            $this->assertStringNotContainsString($document->original_name, $document->path);
            Storage::disk('local')->assertExists($document->path);
        }
    }

    public function test_a_php_payload_disguised_as_a_pdf_is_rejected(): void
    {
        $applicant = User::factory()->applicant()->create();
        $tmp = tempnam(sys_get_temp_dir(), 'avco');
        file_put_contents($tmp, '<?php echo 1; ?>');

        // UploadedFile::fake() reports a MIME type from the file name. A real
        // upload is sniffed from its bytes, which is what the rule checks.
        $evil = new UploadedFile($tmp, 'evil.pdf', 'application/pdf', null, true);

        $this->actingAs($applicant)
            ->post(route('applications.store'), $this->payload([
                'medical_certificate' => $evil,
            ]))
            ->assertSessionHasErrors('medical_certificate');

        $this->assertSame(0, Application::count());

        @unlink($tmp);
    }

    public function test_an_inspector_cannot_submit(): void
    {
        $inspector = User::factory()->inspector()->create();

        $this->actingAs($inspector)
            ->post(route('applications.store'), $this->payload())
            ->assertForbidden();

        $this->assertSame(0, Application::count());
    }

    public function test_missing_required_fields_are_rejected(): void
    {
        $applicant = User::factory()->applicant()->create();

        $this->actingAs($applicant)
            ->post(route('applications.store'), [])
            ->assertSessionHasErrors([
                'full_name',
                'date_of_birth',
                'nationality',
                'national_id',
                'declared_total_hours',
                'declared_pic_hours',
                'declared_solo_hours',
                'declared_cross_country_hours',
                'medical_class',
                'medical_certificate',
                'logbook',
            ]);

        $this->assertSame(0, Application::count());
    }

    /** @param  array<string, mixed>  $overrides */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Amina Wanjiru Kariuki',
            'date_of_birth' => '1998-03-14',
            'nationality' => 'Kenyan',
            'national_id' => '33445566',
            'declared_total_hours' => 52,
            'declared_pic_hours' => 18,
            'declared_solo_hours' => 12,
            'declared_cross_country_hours' => 6,
            'medical_class' => 2,
            'medical_certificate' => UploadedFile::fake()->image('medical.png'),
            'logbook' => UploadedFile::fake()->create('logbook.pdf', 100, 'application/pdf'),
        ], $overrides);
    }
}
