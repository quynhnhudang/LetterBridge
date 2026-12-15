<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreDocumentRequest;
use App\Models\Household;
use App\Models\User;
use App\Uploads\DuplicateDocument;
use App\Uploads\StoreDocument;
use App\Uploads\UnreadableImage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\View\View;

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
            $storeDocument->handle($household, $user, $file);
        } catch (DuplicateDocument|UnreadableImage $e) {
            return back()->withErrors(['document' => __($e->getMessage())]);
        }

        return redirect()
            ->route('households.show', $household)
            ->with('status', __('Uploaded and encrypted.'));
    }
}
