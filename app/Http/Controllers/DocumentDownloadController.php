<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Household;
use App\Vault\DocumentVault;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The only place a document is decrypted for a person. The route has already
 * checked that {document} belongs to {household} and that the user is a member.
 *
 * $household is not used here, but Laravel passes route parameters in order,
 * so it has to be in the signature for $document to receive the document.
 */
final class DocumentDownloadController extends Controller
{
    public function __invoke(Household $household, Document $document, DocumentVault $vault): StreamedResponse
    {
        // Called before streaming starts, so a wrong key fails with a 500, not a broken download.
        $chunks = $vault->decrypt($document->vaultEntry(), $document->id);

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
