<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;
use App\Models\Document\Document;

class DocumentPolicy
{
    public function view(?User $user, Document $document): bool
    {
        if (!$document->published && !$user?->can(Permission::DocumentViewUnpublished)) {
            return false;
        }

        return !$document->restricted || (bool) $user?->can(Permission::DocumentViewRestricted);
    }

    public function manage(User $user)
    {
        return $user->can(Permission::DocumentManage);
    }
}
