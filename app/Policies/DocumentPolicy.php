<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;

/**
 * Role rules inside one company. (Cross-company access is already impossible
 * because of the tenant scope; this policy decides who may manage knowledge.)
 */
class DocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return true;   // owners and agents can see the list
    }

    public function create(User $user): bool
    {
        return $user->isOwner();
    }

    public function delete(User $user, Document $document): bool
    {
        return $user->isOwner();
    }
}
