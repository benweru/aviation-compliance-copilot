<?php

namespace App\Console\Commands;

use App\Enums\DocumentType;
use App\Models\ApplicationDocument;
use App\Services\Demo\SyntheticDocumentFactory;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('avco:restore-demo-files')]
#[Description('Redraw missing demo document PNGs from known_fields without touching applications')]
class RestoreDemoFiles extends Command
{
    public function handle(SyntheticDocumentFactory $docs): int
    {
        $restored = 0;

        ApplicationDocument::query()
            ->whereNotNull('known_fields')
            ->orderBy('id')
            ->each(function (ApplicationDocument $document) use ($docs, &$restored) {
                $disk = Storage::disk('local');
                $onDisk = $disk->exists($document->path);
                $hasBlob = $document->blob()->exists();

                if (! $hasBlob && $onDisk) {
                    $document->storeBlob($disk->get($document->path));
                    $restored++;

                    return;
                }

                if ($onDisk || $hasBlob) {
                    return;
                }

                $png = $this->draw($docs, $document);
                if ($png === null) {
                    return;
                }

                $disk->put($document->path, $png);
                $document->storeBlob($png);
                $restored++;
            });

        $this->info($restored === 0
            ? 'No missing demo files to restore.'
            : "Restored {$restored} demo file(s).");

        return self::SUCCESS;
    }

    private function draw(SyntheticDocumentFactory $docs, ApplicationDocument $document): ?string
    {
        $fields = $document->known_fields;
        if (! is_array($fields) || $fields === []) {
            return null;
        }

        return match ($document->type) {
            DocumentType::MedicalCertificate => $docs->medicalCertificate($fields),
            DocumentType::Logbook => $docs->logbookPage([
                ...$fields,
                'flights' => $fields['flights'] ?? [[
                    'date' => now()->subDays(30)->toDateString(),
                    'aircraft' => '5Y-AVC C172',
                    'route' => 'HKNW-HKNW',
                    'dual' => 1.0,
                    'solo' => 0,
                    'pic' => 0,
                    'xc' => 0,
                ]],
            ]),
            DocumentType::IdentityDocument => $docs->identityDocument([
                ...$fields,
                'nationality' => $fields['nationality'] ?? 'Kenyan',
            ]),
        };
    }
}
