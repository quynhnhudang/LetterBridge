<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Household;
use App\Models\User;
use App\Review\ReopenReview;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Letterbridge\Domain\Document\DocumentStatus;

final class DocumentReopenController extends Controller
{
    /** Explains what reopening does before the Helper confirms it. */
    public function create(Household $household, Document $document): View|RedirectResponse
    {
        if ($document->status !== DocumentStatus::Confirmed) {
            return redirect()->route('households.documents.show', [$household, $document]);
        }

        return view('documents.reopen', [
            'household' => $household,
            'document' => $document,
            'obligation' => $document->obligation,
        ]);
    }

    public function store(
        Household $household,
        Document $document,
        ReopenReview $reopenReview,
        #[CurrentUser] User $user,
    ): RedirectResponse {
        if (! $reopenReview->handle($document, $user)) {
            return redirect()->route('households.documents.show', [$household, $document]);
        }

        return redirect()
            ->route('households.documents.review', [$household, $document])
            ->with('status', __('Reopened. Check the details again, then confirm.'));
    }
}
