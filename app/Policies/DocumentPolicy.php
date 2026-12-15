<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Document;
use App\Models\User;
use Illuminate\Auth\Access\Response;

final class DocumentPolicy
{
    public function download(User $user, Document $document): Response
    {
        return $document->household->hasMember($user) ? Response::allow() : Response::denyAsNotFound();
    }
}
