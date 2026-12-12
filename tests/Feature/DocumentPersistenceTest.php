<?php

namespace Tests\Feature;

use App\Enums\DocumentType;
use App\Http\Presenters\ApplicationPresenter;
use App\Models\ApplicationDocument;
use App\Models\User;
use App\Services\Demo\SyntheticDocumentFactory;
use App\Services\Workflow\ApplicationWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesApplications;
use Tests\TestCase;

class DocumentPersistenceTest extends TestCase
{
    use CreatesApplications, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_document_is_served_from_blob_after_disk_file_is_removed(): void
    {
        $owner = User::factory()->applicant()->create();
        $document = $this->storeSyntheticPng($owner);
        $expected = $document->contents();

        Storage::disk('local')->delete($document->path);
        $this->assertFalse(Storage::disk('local')->exists($document->path));

        $this->actingAs($owner)
            ->get(route('documents.show', ['document' => $document, 'filename' => $document->downloadName()]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $this->assertSame($expected, $document->fresh()->contents());
    }

    public function test_content_disposition_and_presenter_url_use_the_clean_filename(): void
    {
        $owner = User::factory()->applicant()->create();
        $document = $this->storeSyntheticPng($owner, 'My Scan (1).png');

        $url = ApplicationPresenter::document($document->fresh())['url'];
        $this->assertStringEndsWith('/'.$document->downloadName(), $url);

        $this->actingAs($owner)
            ->get($url)
            ->assertOk()
            ->assertHeader(
                'Content-Disposition',
                'inline; filename='.$document->downloadName(),
            );
    }

    public function test_absolute_path_restores_disk_file_from_blob(): void
    {
        $owner = User::factory()->applicant()->create();
        $document = $this->storeSyntheticPng($owner);

        Storage::disk('local')->delete($document->path);
        $this->assertFalse(Storage::disk('local')->exists($document->path));

        $path = $document->fresh()->absolutePath();

        $this->assertTrue(Storage::disk('local')->exists($document->path));
        $this->assertTrue(is_file($path));
        $this->assertSame($document->contents(), file_get_contents($path));
    }

    public function test_document_returns_404_when_neither_blob_nor_file_exists(): void
    {
        $owner = User::factory()->applicant()->create();
        $document = $this->storeSyntheticPng($owner);

        Storage::disk('local')->delete($document->path);
        $document->blob()->delete();

        $this->actingAs($owner)
            ->get(route('documents.show', $document))
            ->assertNotFound();
    }

    private function storeSyntheticPng(User $owner, string $originalName = 'medical_certificate.png'): ApplicationDocument
    {
        $application = app(ApplicationWorkflow::class)->submit($owner, $this->validDeclared(), []);
        $known = $this->matchingDocuments($this->validDeclared())['medical_certificate'];
        $png = app(SyntheticDocumentFactory::class)->medicalCertificate($known);

        $tmp = tempnam(sys_get_temp_dir(), 'avco').'.png';
        file_put_contents($tmp, $png);
        $file = new UploadedFile($tmp, $originalName, 'image/png', null, true);
        $document = app(ApplicationWorkflow::class)->storeDocument(
            $application,
            DocumentType::MedicalCertificate,
            $file,
            $known,
        );
        @unlink($tmp);

        return $document->fresh(['blob']);
    }
}
