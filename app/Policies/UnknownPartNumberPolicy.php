<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

class UnknownPartNumberPolicy
{
    public function manage(User $user): bool
    {
        return $user->can(Permission::UnknownPartNumberManage);
    }
}
