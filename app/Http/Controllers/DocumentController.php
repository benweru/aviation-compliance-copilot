<?php

namespace App\Http\Controllers;

use App\Models\ApplicationDocument;
use App\Services\Audit\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/** Serves an uploaded document from private storage or the DB blob, only to people allowed to see it. */
class DocumentController extends Controller
{
    public function show(Request $request, ApplicationDocument $document, AuditLog $audit): Response
    {
        Gate::authorize('view', $document->application);

        $bytes = $document->contents();
        if ($bytes === null) {
            abort(404);
        }

        $audit->record('document.access_requested', $request->user(), $document, [
            'reference' => $document->application->reference,
        ]);

        return response($bytes, 200, [
            'Content-Type' => $document->mime,
            'Content-Disposition' => HeaderUtils::makeDisposition(
                'inline',
                $document->downloadName(),
            ),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
            'Cache-Control' => 'private, max-age=300',
        ]);
    }
}
