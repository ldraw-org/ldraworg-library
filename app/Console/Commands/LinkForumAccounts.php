<?php

namespace App\Console\Commands;

use App\Jobs\SyncForumGroups;
use App\Models\User;
use App\Services\External\Discourse;
use App\Services\External\DiscourseRequestFailed;
use App\Services\User\ForumAccountMatcher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Sleep;

#[Signature('lib:link-forum-accounts
    {--dry-run : List the accounts that would be linked without saving them}')]
#[Description('Find the forum account of each user not yet linked to one, link it and list the users left unlinked')]
class LinkForumAccounts extends Command
{
    /** Each user takes up to three forum requests; the forum allows 60 API requests a minute across all keys. */
    protected const int SECONDS_BETWEEN_USERS = 3;

    public function handle(Discourse $discourse, ForumAccountMatcher $matcher): int
    {
        if (!$discourse->isConfigured()) {
            $this->error('The forum API is not configured');
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $users = User::whereNull('forum_user_id')
            ->where('is_legacy', false)
            ->where('is_synthetic', false)
            ->where('is_ptadmin', false)
            ->orderBy('name')
            ->get();

        $linked = [];
        $unlinked = [];
        $bar = $this->output->createProgressBar($users->count());
        foreach ($users->values() as $index => $user) {
            $bar->advance();
            if ($index > 0) {
                Sleep::for(self::SECONDS_BETWEEN_USERS)->seconds();
            }

            try {
                [$account, $how] = $matcher->match($user);
            } catch (DiscourseRequestFailed $e) {
                $unlinked[] = [$user->name, $user->realname, "forum request failed: {$e->getMessage()}"];
                continue;
            }

            if (is_null($account)) {
                $unlinked[] = [$user->name, $user->realname, $how];
                continue;
            }

            $holder = User::where('forum_user_id', $account->id)->value('name');
            if (!is_null($holder)) {
                $unlinked[] = [$user->name, $user->realname, "forum account {$account->username} is already linked to {$holder}"];
                continue;
            }

            if (!$dryRun) {
                User::whereKey($user->id)->update([
                    'forum_user_id' => $account->id,
                    'forum_username' => $account->username,
                    'forum_last_seen_at' => $account->lastSeenAt,
                ]);
            }
            $linked[] = [$user->name, $user->realname, $account->username, $how];
        }
        $bar->finish();
        $this->newLine(2);

        $this->info(($dryRun ? 'Would link ' : 'Linked ') . count($linked) . ' users to their forum accounts');
        if (!$dryRun && $linked !== []) {
            SyncForumGroups::dispatch();
            $this->info('Queued adding them to their forum groups');
        }
        if ($linked !== []) {
            $this->table(['User Name', 'Name', 'Forum Username', 'Matched By'], $linked);
        }
        if ($unlinked !== []) {
            $this->warn(count($unlinked) . ' users were left unlinked:');
            $this->table(['User Name', 'Name', 'Reason'], $unlinked);
        }

        return self::SUCCESS;
    }
}
