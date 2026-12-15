<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ConfirmReviewRequest;
use App\Models\Document;
use App\Models\Household;
use App\Models\User;
use App\Review\ConfirmReview;
use App\Review\LoadReview;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Extraction\DocumentType;

final class DocumentReviewController extends Controller
{
    public function edit(Household $household, Document $document, LoadReview $loadReview): View|RedirectResponse
    {
        if ($document->status !== DocumentStatus::NeedsReview) {
            return redirect()->route('households.documents.show', [$household, $document]);
        }

        return view('documents.review', [
            'household' => $household,
            'document' => $document,
            'types' => DocumentType::cases(),
            ...$loadReview->for($document),
        ]);
    }

    public function update(
        ConfirmReviewRequest $request,
        Household $household,
        Document $document,
        ConfirmReview $confirmReview,
        #[CurrentUser] User $user,
    ): RedirectResponse {
        /** @var array<string, string|null> $input */
        $input = $request->validated();
        $obligation = $confirmReview->handle($document, $user, $input);

        $redirect = redirect()->route('households.documents.show', [$household, $document]);

        return $obligation === null ? $redirect : $redirect->with('status', __('Confirmed. The deadline is saved.'));
    }
}
