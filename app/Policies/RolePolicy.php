<?php

namespace App\Policies;

use App\Enums\Permission;
use Spatie\Permission\Models\Role;
use App\Models\User;

class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::RoleManage);
    }

    /**
     * The Super Admin role may only be changed by Super Admins, who pass through Gate::before.
     */
    public function manage(User $user, Role $role): bool
    {
        return $role->name !== 'Super Admin' && $user->can(Permission::RoleManage);
    }
}
