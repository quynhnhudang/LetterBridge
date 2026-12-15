<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentStatusResource;
use App\Models\Document;
use App\Models\Household;

final class DocumentController extends Controller
{
    /** A letter's status only: no file name, text or field values (D23). */
    public function show(Household $household, Document $document): DocumentStatusResource
    {
        return new DocumentStatusResource($document);
    }
}
