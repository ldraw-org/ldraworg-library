<?php

namespace App\Jobs;

use App\Services\User\ForumAccountSync;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Timeout;

/**
 * Keeps the forum's linked users group in step with the linked users and adds linked users to the forum groups
 * mapped to their roles. Dispatched whenever the library changes a user's forum link or roles. Unique only until
 * it starts, so a change made while it runs queues another run.
 */
#[Timeout(300)]
#[Queue('maintenance')]
class SyncForumGroups implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use Queueable;

    public function handle(ForumAccountSync $sync): void
    {
        $sync->syncGroups();
    }
}
