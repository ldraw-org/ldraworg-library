<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

class UserPolicy
{
    public function add(User $user)
    {
        return $user->can(Permission::UserAdd);
    }

    /**
     * Super Admins may only be edited by other Super Admins, who pass through Gate::before.
     */
    public function update(User $user, User $model)
    {
        return $user->id !== $model->id &&
            !$model->hasRole('Super Admin') &&
            $user->can(Permission::UserUpdate);
    }

    public function delete(User $user, User $model)
    {
        return $user->can('update', $model) && $user->can(Permission::UserDelete);
    }

}
