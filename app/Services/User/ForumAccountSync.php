<?php

namespace App\Services\User;

use App\Models\User;
use App\Services\External\Discourse;
use App\Services\External\DiscourseUser;
use Carbon\CarbonImmutable;

/**
 * Keeps each linked user's forum username and last forum activity in step with the Discourse forum.
 * Writes go straight to the users table, so a sync never fires the user observer.
 */
class ForumAccountSync
{
    /** Reach back past the newest stored activity, so users seen while the last sync ran are not missed. */
    protected const int SYNC_OVERLAP_MINUTES = 10;

    /** How far back the first sync looks when no linked user has any forum activity yet. */
    protected const int FIRST_SYNC_HOURS = 24;

    public function __construct(
        protected Discourse $discourse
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
     * Updates linked users seen on the forum since the newest activity already stored. Does nothing if the forum
     * API is not configured.
     *
     * @return int the number of users updated
     */
    public function syncRecentActivity(): int
    {
        if (!$this->discourse->isConfigured()) {
            return 0;
        }

        $newest = User::max('forum_last_seen_at');
        $since = is_null($newest)
            ? CarbonImmutable::now()->subHours(self::FIRST_SYNC_HOURS)
            : CarbonImmutable::parse($newest)->subMinutes(self::SYNC_OVERLAP_MINUTES);

        $seen = $this->discourse->usersSeenSince($since)->keyBy('id');
        if ($seen->isEmpty()) {
            return 0;
        }

        $updated = 0;
        User::whereIn('forum_user_id', $seen->keys())
            ->get(['id', 'forum_user_id'])
            ->each(function (User $user) use ($seen, &$updated): void {
                /** @var DiscourseUser $account */
                $account = $seen->get($user->forum_user_id);
                $updated += User::whereKey($user->id)->update([
                    'forum_username' => $account->username,
                    'forum_last_seen_at' => $account->lastSeenAt,
                ]);
            });

        return $updated;
    }
}
