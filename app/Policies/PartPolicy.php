<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Part\Part;
use App\Models\User;
use App\Settings\LibrarySettings;

class PartPolicy
{
    public function __construct(
        protected LibrarySettings $settings
    ) {
    }

    public function create(User $user)
    {
        return !$this->settings->tracker_locked &&
            $user->can(Permission::PartSubmitRegular) &&
            $user->ca_confirm === true;
    }

    public function update(User $user, Part $part)
    {
        return !$this->settings->tracker_locked &&
            $part->isUnofficial() &&
            $user->can(Permission::PartEditHeader) &&
            $user->ca_confirm === true;
    }

    public function updatePreview(User $user, Part $part)
    {
        return !$this->settings->tracker_locked &&
            $user->can(Permission::PartEditHeader) &&
            $user->ca_confirm === true;
    }

    public function move(User $user, Part $part)
    {
        // Official parts outside the parts folder are obsoleted rather than moved
        return !$this->settings->tracker_locked &&
            ($part->isUnofficial() || $part->type->inPartsFolder()) &&
            $user->can(Permission::PartEditNumber) &&
            $user->ca_confirm === true;
    }

    public function flagManualHold(User $user, Part $part)
    {
        return !$this->settings->tracker_locked &&
            $part->isUnofficial() &&
            $user->can(Permission::PartFlagManualHold);
    }

    public function flagDelete(User $user, Part $part)
    {
        return !$this->settings->tracker_locked &&
            $part->isUnofficial() &&
            $user->can(Permission::PartFlagDelete);
    }

    public function flagError(User $user, Part $part)
    {
        return $user->can(Permission::PartFlagError);
    }

    /**
     * Dismissing or restoring a warning, which does not change the part itself.
     */
    public function dismissWarning(User $user, Part $part): bool
    {
        return $user->can(Permission::PartWarningDismiss);
    }

    public function delete(User $user, Part $part)
    {
        return !$this->settings->tracker_locked &&
            $part->isUnofficial() &&
            $user->can(Permission::PartDelete);
    }

    /**
     * Linking a part to a Rebrickable part by hand, for parts the Rebrickable downloads do not match.
     */
    public function linkRebrickable(User $user): bool
    {
        return !$this->settings->tracker_locked &&
            $user->can(Permission::RebrickablePartLink);
    }
}
