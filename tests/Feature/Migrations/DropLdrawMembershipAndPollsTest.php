<?php

use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function runDropMembershipMigration(): void
{
    $migration = require database_path('migrations/2026_12_14_011544_drop_ldraw_membership_and_polls.php');
    $migration->up();
}

it('deletes users whose only role is LDraw Member and keeps everyone else', function () {
    $memberRole = Role::findOrCreate('LDraw Member');
    $otherRole = Role::findOrCreate('Library Reviewer');

    $memberOnly = User::factory()->create();
    $memberOnly->assignRole($memberRole);

    $memberWithOtherRole = User::factory()->create();
    $memberWithOtherRole->assignRole($memberRole, $otherRole);

    $memberWithRecords = User::factory()->create();
    $memberWithRecords->assignRole($memberRole);
    Vote::factory()->create(['user_id' => $memberWithRecords->id]);

    $noRoles = User::factory()->create();

    runDropMembershipMigration();

    expect(User::find($memberOnly->id))->toBeNull()
        ->and(User::find($memberWithOtherRole->id)?->getRoleNames()->all())->toBe(['Library Reviewer'])
        ->and(User::find($memberWithRecords->id))->not->toBeNull()
        ->and(User::find($noRoles->id))->not->toBeNull()
        ->and(Role::where('name', 'LDraw Member')->exists())->toBeFalse();
});
