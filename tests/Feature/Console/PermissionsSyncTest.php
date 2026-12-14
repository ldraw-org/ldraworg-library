<?php

use App\Enums\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('creates permissions the enum defines but the database lacks', function () {
    PermissionModel::findByName(Permission::PartReleaseViewProgress->value)->delete();

    $this->artisan('lib:permissions-sync')
        ->expectsOutputToContain('Created permission release.progress.view')
        ->assertSuccessful();

    expect(PermissionModel::where('name', Permission::PartReleaseViewProgress->value)->exists())->toBeTrue()
        ->and(PermissionModel::count())->toBe(count(Permission::cases()));
});

it('reports permissions the enum no longer defines without deleting them', function () {
    PermissionModel::findOrCreate('retired.permission');

    $this->artisan('lib:permissions-sync')
        ->expectsOutputToContain('Permission retired.permission is no longer defined')
        ->doesntExpectOutputToContain('Created permission')
        ->assertSuccessful();

    expect(PermissionModel::where('name', 'retired.permission')->exists())->toBeTrue();
});

it('deletes permissions the enum no longer defines when asked to', function () {
    $role = Role::findOrCreate('Retired Role');
    $role->givePermissionTo(PermissionModel::findOrCreate('retired.permission'), Permission::PartReleaseViewProgress->value);

    $this->artisan('lib:permissions-sync', ['--delete-undefined' => true])
        ->expectsOutputToContain('Deleted permission retired.permission')
        ->doesntExpectOutputToContain('is no longer defined')
        ->assertSuccessful();

    expect(PermissionModel::where('name', 'retired.permission')->exists())->toBeFalse()
        ->and(PermissionModel::count())->toBe(count(Permission::cases()))
        ->and($role->fresh()->permissions->pluck('name')->all())->toBe([Permission::PartReleaseViewProgress->value]);
});
