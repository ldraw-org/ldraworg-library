<?php

namespace App\Jobs;

use App\Services\User\ForumAccountSync;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Timeout;

/**
 * Refreshes linked users' forum usernames and last forum activity, keeps the forum's linked users group in
 * step with the linked users, and adds linked users to the forum groups mapped to their roles.
 */
#[Timeout(300)]
#[Queue('maintenance')]
class SyncForumAccounts implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public function handle(ForumAccountSync $sync): void
    {
        $sync->sync();
        $sync->syncRoleGroups();
    }
}
