<?php

namespace App\Jobs;

use App\Services\User\ForumAccountSync;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Timeout;

/**
 * Refreshes the forum username and last forum activity of linked users seen on the forum recently.
 */
#[Timeout(300)]
#[Queue('maintenance')]
class SyncForumActivity implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public function handle(ForumAccountSync $sync): void
    {
        $sync->syncRecentActivity();
    }
}
