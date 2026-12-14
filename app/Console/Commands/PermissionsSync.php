<?php

namespace App\Console\Commands;

use App\Services\User\SyncPermissions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('lib:permissions-sync {--delete-undefined : Delete permissions App\Enums\Permission no longer defines, removing them from every role and user}')]
#[Description('Create missing permissions defined in App\Enums\Permission and report, or with --delete-undefined delete, those it no longer defines')]
class PermissionsSync extends Command
{
    public function handle(SyncPermissions $syncPermissions): void
    {
        $permissions = $syncPermissions->handle((bool) $this->option('delete-undefined'));

        foreach ($permissions['created'] as $name) {
            $this->info("Created permission {$name}");
        }
        foreach ($permissions['deleted'] as $name) {
            $this->info("Deleted permission {$name}");
        }
        foreach ($permissions['undefined'] as $name) {
            $this->warn("Permission {$name} is no longer defined in App\\Enums\\Permission; once it is verified unused, run with --delete-undefined to delete it");
        }
    }
}
