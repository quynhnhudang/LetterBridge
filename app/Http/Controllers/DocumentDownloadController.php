<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Activity\ActivityAction;
use App\Activity\ActivityLogger;
use App\Models\Document;
use App\Models\Household;
use App\Vault\DecryptionFailed;
use App\Vault\DocumentVault;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The only place a document is decrypted for a person. The route has already
 * checked that {document} belongs to {household} and that the user is a member.
 */
final class DocumentDownloadController extends Controller
{
    public function __invoke(Household $household, Document $document, DocumentVault $vault, ActivityLogger $activity): StreamedResponse|Response
    {
        // Called before streaming starts, so a wrong key or a damaged header gets an
        // error page instead of a broken download. The log gets only the document ID
        // and the exception's class.
        try {
            $chunks = $vault->decrypt($document->vaultEntry(), $document->id);
        } catch (DecryptionFailed $e) {
            Log::warning('Decrypting a document for download failed.', [
                'document_id' => $document->id,
                'exception' => $e::class,
            ]);

            return response()->view('documents.download-failed', [
                'household' => $household,
                'document' => $document,
            ], 500);
        }

        $activity->record(ActivityAction::DocumentDownloaded, $household->id, $document);

        return response()->streamDownload(
            function () use ($chunks): void {
                foreach ($chunks as $chunk) {
                    echo $chunk;
                }
            },
            $document->original_name,
            [
                'Content-Type' => $document->mime,
                'Content-Length' => (string) $document->size_bytes,
                'Cache-Control' => 'no-store, private',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }
}
