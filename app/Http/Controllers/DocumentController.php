<?php

namespace App\Http\Controllers;

use App\Models\ApplicationDocument;
use App\Services\Audit\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Streams an uploaded document from private storage, only to people allowed to see it. */
class DocumentController extends Controller
{
    public function show(Request $request, ApplicationDocument $document, AuditLog $audit): StreamedResponse
    {
        Gate::authorize('view', $document->application);

        if (! Storage::disk('local')->exists($document->path)) {
            abort(404);
        }

        $audit->record('document.access_requested', $request->user(), $document, [
            'reference' => $document->application->reference,
        ]);

        return Storage::disk('local')->response($document->path, $document->original_name, [
            'Content-Type' => $document->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
            'Cache-Control' => 'private, max-age=300',
        ], 'inline');
    }
}
