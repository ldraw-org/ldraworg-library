<?php

namespace App\Services\User;

use App\Models\User;
use App\Services\External\Discourse;
use App\Services\External\DiscourseRequestFailed;
use App\Services\External\DiscourseUser;
use App\Settings\LibrarySettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Keeps linked users' forum usernames and last forum activity in step with the Discourse forum, through a
 * private forum group (ldraw.discourse.linked_users_group) holding every linked forum account. Reading the
 * group's members needs no staff rights, only ownership of the group. Writes go straight to the users
 * table, so a sync never fires the user observer.
 */
class ForumAccountSync
{
    public function __construct(
        protected Discourse $discourse,
        protected LibrarySettings $settings,
    ) {
    }

    /**
     * Links users to the forum accounts imported from their MyBB accounts. Users already linked are left alone.
     *
     * @param iterable<int, array{0: string, 1: string, 2: string, 3?: ?string}> $rows
     *     MyBB uid, Discourse user id, Discourse username and, if the user was ever seen, the ISO 8601 last seen time
     * @return int the number of users linked
     */
    public function importLinks(iterable $rows): int
    {
        $linked = 0;
        foreach ($rows as $row) {
            [$mybbUserId, $forumUserId, $forumUsername] = $row;
            $lastSeenAt = $row[3] ?? '';

            $linked += User::where('mybb_user_id', $mybbUserId)
                ->whereNull('forum_user_id')
                ->update([
                    'forum_user_id' => (int) $forumUserId,
                    'forum_username' => $forumUsername,
                    'forum_last_seen_at' => $lastSeenAt === '' ? null : CarbonImmutable::parse($lastSeenAt),
                ]);
        }

        return $linked;
    }

    /**
     * Updates linked users' forum usernames and last forum activity from the linked users group, then brings
     * the group's members in line with the linked users. Does nothing if the forum API is not configured.
     *
     * @return int the number of users updated
     * @throws DiscourseRequestFailed
     */
    public function sync(): int
    {
        if (!$this->discourse->isConfigured()) {
            return 0;
        }

        $group = (string) config('ldraw.discourse.linked_users_group');
        $members = $this->discourse->groupMembers($group)->keyBy('id');
        $linked = User::whereNotNull('forum_user_id')->get(['id', 'forum_user_id', 'forum_username', 'forum_last_seen_at']);

        $updated = 0;
        foreach ($linked as $user) {
            $member = $members->get($user->forum_user_id);
            if (!is_null($member)) {
                $updated += $this->updateFromMember($user, $member);
            }
        }

        $this->syncMembers($group, $members, $linked->pluck('forum_user_id')->all());

        return $updated;
    }

    /**
     * Adds linked users to the forum groups mapped to the roles they hold (LibrarySettings::$forum_role_groups).
     * Members are never removed, as forum admins may also manage these groups. A group that fails, for example
     * because it was renamed on the forum, is logged and the other groups still sync.
     */
    public function syncRoleGroups(): void
    {
        if (!$this->discourse->isConfigured()) {
            return;
        }

        foreach ($this->settings->forum_role_groups as ['group' => $group, 'roles' => $roles]) {
            try {
                $this->addRoleHolders($group, $roles);
            } catch (DiscourseRequestFailed $e) {
                Log::warning("Forum group {$group} was not synced: {$e->getMessage()}");
            }
        }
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
