<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

class UnknownPartNumberPolicy
{
    /**
     * Reserving numbers, which only those who may submit parts need.
     */
    public function create(User $user): bool
    {
        return $user->can(Permission::PartSubmitRegular);
    }

    public function manage(User $user): bool
    {
        return $user->can(Permission::UnknownPartNumberManage);
    }
}
