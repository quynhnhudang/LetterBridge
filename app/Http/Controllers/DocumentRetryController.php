<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Household;
use App\Reading\RetryReading;
use Illuminate\Http\RedirectResponse;

final class DocumentRetryController extends Controller
{
    public function __invoke(Household $household, Document $document, RetryReading $retryReading): RedirectResponse
    {
        $redirect = redirect()->route('households.documents.show', [$household, $document]);

        // When nothing was retried, the document page explains the current status.
        return $retryReading->handle($document)
            ? $redirect->with('status', __('We\'ll try reading this letter again.'))
            : $redirect;
    }
}
