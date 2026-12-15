<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Activity\ActivityAction;
use App\Activity\ActivityLogger;
use App\Models\Document;
use App\Models\Household;
use App\Vault\DocumentVault;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The only place a document is decrypted for a person. The route has already
 * checked that {document} belongs to {household} and that the user is a member.
 */
final class DocumentDownloadController extends Controller
{
    public function __invoke(Household $household, Document $document, DocumentVault $vault, ActivityLogger $activity): StreamedResponse
    {
        // Called before streaming starts, so a wrong key fails with a 500, not a broken download.
        $chunks = $vault->decrypt($document->vaultEntry(), $document->id);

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
