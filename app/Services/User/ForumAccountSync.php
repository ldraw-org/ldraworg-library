<?php

namespace App\Services\User;

use App\Models\User;
use App\Services\External\Discourse;
use App\Services\External\DiscourseRequestFailed;
use App\Services\External\DiscourseUser;
use App\Settings\LibrarySettings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Keeps linked users in step with the Discourse forum through a private forum group
 * (ldraw.discourse.linked_users_group) holding every linked forum account. Reading the group's members needs
 * no staff rights, only ownership of the group.
 *
 * Forum usernames and activity change on the forum, so refreshActivity() only reads. Group memberships only
 * change when the library changes a user, so syncGroups() writes and runs when that happens.
 */
class ForumAccountSync
{
    public function __construct(
        protected Discourse $discourse,
        protected LibrarySettings $settings,
    ) {
    }

    /**
     * Updates linked users' forum usernames and last forum activity from the members of the linked users group.
     * Never writes to the forum. Writes go straight to the users table, so it never fires the user observer.
     * Does nothing if the forum API is not configured.
     *
     * @return int the number of users updated
     * @throws DiscourseRequestFailed
     */
    public function refreshActivity(): int
    {
        if (!$this->discourse->isConfigured()) {
            return 0;
        }

        $members = $this->discourse->groupMembers($this->linkedUsersGroup())->keyBy('id');
        $linked = User::whereNotNull('forum_user_id')->get(['id', 'forum_user_id', 'forum_username', 'forum_last_seen_at']);

        $updated = 0;
        foreach ($linked as $user) {
            $member = $members->get($user->forum_user_id);
            if (!is_null($member)) {
                $updated += $this->updateFromMember($user, $member);
            }
        }

        return $updated;
    }

    /**
     * Brings the linked users group's members in line with the linked users, then adds linked users to the
     * forum groups mapped to the roles they hold (LibrarySettings::$forum_role_groups). Members of mapped groups
     * are never removed, as forum admins may also manage those groups. A mapped group that fails, for example
     * because it was renamed on the forum, is logged and the other groups still sync. Does nothing if the forum
     * API is not configured.
     *
     * @throws DiscourseRequestFailed if the linked users group cannot be synced
     */
    public function syncGroups(): void
    {
        if (!$this->discourse->isConfigured()) {
            return;
        }

        $group = $this->linkedUsersGroup();
        $this->syncMembers(
            $group,
            $this->discourse->groupMembers($group)->keyBy('id'),
            User::whereNotNull('forum_user_id')->pluck('forum_user_id')->all()
        );

        foreach ($this->settings->forum_role_groups as ['group' => $group, 'roles' => $roles]) {
            try {
                $this->addRoleHolders($group, $roles);
            } catch (DiscourseRequestFailed $e) {
                Log::warning("Forum group {$group} was not synced: {$e->getMessage()}");
            }
        }
    }

    protected function linkedUsersGroup(): string
    {
        return (string) config('ldraw.discourse.linked_users_group');
    }

    /**
     * @param array<int, string> $roles
     * @throws DiscourseRequestFailed
     */
    protected function addRoleHolders(string $group, array $roles): void
    {
        $roleHolderIds = User::whereNotNull('forum_user_id')
            ->whereHas('roles', fn ($query) => $query->whereIn('name', $roles))
            ->pluck('forum_user_id')
            ->all();
        if ($roleHolderIds === []) {
            return;
        }

        $memberIds = $this->discourse->groupMembers($group)->pluck('id')->all();
        $toAdd = array_values(array_diff($roleHolderIds, $memberIds));
        if ($toAdd === []) {
            return;
        }

        $groupId = $this->discourse->groupId($group)
            ?? throw new DiscourseRequestFailed("The forum has no group named {$group}");
        $this->discourse->addGroupMembers($groupId, $toAdd);
    }

    /**
     * Activity is only replaced, never cleared, as Discourse leaves it out for members who hide their profile.
     */
    protected function updateFromMember(User $user, DiscourseUser $member): int
    {
        $changes = [];
        if ($member->username !== $user->forum_username) {
            $changes['forum_username'] = $member->username;
        }
        if (
            !is_null($member->lastSeenAt)
            && (is_null($user->forum_last_seen_at) || !$member->lastSeenAt->equalTo($user->forum_last_seen_at))
        ) {
            $changes['forum_last_seen_at'] = $member->lastSeenAt;
        }

        return $changes === [] ? 0 : User::whereKey($user->id)->update($changes);
    }

    /**
     * Owners are left to the forum's admins: they already count as members and are never removed.
     *
     * @param Collection<int, DiscourseUser> $members
     * @param array<int, int> $linkedIds
     * @throws DiscourseRequestFailed
     */
    protected function syncMembers(string $group, Collection $members, array $linkedIds): void
    {
        $toAdd = array_values(array_diff($linkedIds, $members->keys()->all()));
        $toRemove = array_values(array_diff(
            $members->reject(fn (DiscourseUser $member): bool => $member->isGroupOwner)->keys()->all(),
            $linkedIds
        ));
        if ($toAdd === [] && $toRemove === []) {
            return;
        }

        $groupId = $this->discourse->groupId($group)
            ?? throw new DiscourseRequestFailed("The forum has no group named {$group}");
        if ($toAdd !== []) {
            $this->discourse->addGroupMembers($groupId, $toAdd);
        }
        if ($toRemove !== []) {
            $this->discourse->removeGroupMembers($groupId, $toRemove);
        }
    }
}
