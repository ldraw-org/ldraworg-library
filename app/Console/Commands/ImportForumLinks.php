<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\User\ForumAccountSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use SplFileObject;

#[Signature('lib:import-forum-links
    {file : CSV of MyBB uid, Discourse user id, Discourse username and last seen time, one forum account per line}')]
#[Description('Link users to the forum accounts imported from their MyBB accounts and list the users left unlinked')]
class ImportForumLinks extends Command
{
    public function handle(ForumAccountSync $sync): int
    {
        $path = (string) $this->argument('file');
        if (!is_readable($path)) {
            $this->error("Cannot read {$path}");
            return self::FAILURE;
        }

        $file = new SplFileObject($path);
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD | SplFileObject::DROP_NEW_LINE);
        $rows = (function () use ($file): iterable {
            foreach ($file as $row) {
                if (is_array($row) && count($row) >= 3) {
                    yield $row;
                }
            }
        })();

        $this->info("Linked {$sync->importLinks($rows)} users to their forum accounts");

        $unlinked = User::whereNull('forum_user_id')
            ->where('is_legacy', false)
            ->where('is_synthetic', false)
            ->where('is_ptadmin', false)
            ->orderBy('name')
            ->get(['name', 'realname', 'mybb_user_id']);
        if ($unlinked->isNotEmpty()) {
            $this->warn("{$unlinked->count()} users have no forum account linked:");
            $this->table(
                ['User Name', 'Name', 'MyBB uid'],
                $unlinked->map(fn (User $user): array => [$user->name, $user->realname, $user->mybb_user_id ?? ''])->all()
            );
        }

        return self::SUCCESS;
    }
}
