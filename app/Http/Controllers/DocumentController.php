<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreDocumentRequest;
use App\Models\Document;
use App\Models\Household;
use App\Models\User;
use App\Translation\LetterSummary;
use App\Uploads\DuplicateDocument;
use App\Uploads\StoreDocument;
use App\Uploads\UnreadableImage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\View\View;
use Letterbridge\Domain\Document\DocumentStatus;

final class DocumentController extends Controller
{
    public function create(Household $household): View
    {
        return view('documents.create', ['household' => $household]);
    }

    public function store(
        StoreDocumentRequest $request,
        Household $household,
        StoreDocument $storeDocument,
        #[CurrentUser] User $user,
    ): RedirectResponse {
        $file = $request->file('document');

        if (! $file instanceof UploadedFile) {
            return back()->withErrors(['document' => __('Choose a file to upload.')]);
        }

        try {
            $document = $storeDocument->handle($household, $user, $file);
        } catch (DuplicateDocument|UnreadableImage $e) {
            return back()->withErrors(['document' => __($e->getMessage())]);
        }

        return redirect()
            ->route('households.documents.show', [$household, $document])
            ->with('status', __('Uploaded and encrypted.'));
    }

    public function show(Household $household, Document $document, #[CurrentUser] User $user): View
    {
        $obligation = $document->status === DocumentStatus::Confirmed ? $document->obligation : null;
        $reader = $household->memberFor($user);

        return view('documents.show', [
            'household' => $household,
            'document' => $document,
            'summary' => $obligation !== null && $reader !== null ? LetterSummary::for($obligation, $reader) : null,
        ]);
    }

    /**
     * The status part of the document page, for htmx to swap in.
     *
     * - 204 when nothing changed since the page last showed it ("shown"), so
     *   htmx swaps nothing and screen readers do not repeat the same news.
     * - 286 once processing has ended: htmx swaps in the result and stops polling.
     */
    public function status(Request $request, Household $household, Document $document): Response
    {
        $processing = $document->status->isBeingProcessed();

        if ($processing && $request->query('shown') === $document->status->value) {
            return response()->noContent();
        }

        return response()->view(
            'documents.status',
            ['household' => $household, 'document' => $document],
            $processing ? Response::HTTP_OK : 286,
        );
    }
}
