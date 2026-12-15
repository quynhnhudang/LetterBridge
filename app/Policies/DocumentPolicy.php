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

    /**
     * Only Helpers may send a failed letter to be read again. Whether this
     * letter can be retried is a rule about the letter, checked by RetryReading.
     */
    public function retry(User $user, Document $document): Response
    {
        if (! $document->household->hasMember($user)) {
            return Response::denyAsNotFound();
        }

        return $document->household->hasHelper($user) ? Response::allow() : Response::deny();
    }

    public function download(User $user, Document $document): Response
    {
        return $document->household->hasMember($user) ? Response::allow() : Response::denyAsNotFound();
    }
}
