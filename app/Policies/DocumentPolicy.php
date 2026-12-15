<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Document;
use App\Models\User;
use Illuminate\Auth\Access\Response;

final class DocumentPolicy
{
    /**
     * Any member of the document's household may see its page and status.
     * Everyone else gets 404, as if it did not exist.
     */
    public function view(User $user, Document $document): Response
    {
        return $document->household->hasMember($user) ? Response::allow() : Response::denyAsNotFound();
    }

    public function download(User $user, Document $document): Response
    {
        return $document->household->hasMember($user) ? Response::allow() : Response::denyAsNotFound();
    }
}
