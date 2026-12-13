<?php

use App\Enums\Permission;
use App\Livewire\Dashboard\Admin\Pages\LibrarySettingsPage;
use App\Models\User;
use App\Settings\LibrarySettings;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'ldraw.discourse.url' => 'https://forums.test',
        'ldraw.discourse.api_key' => 'test-key',
        'ldraw.discourse.api_username' => 'ldraw-library',
    ]);
    Http::preventStrayRequests();

    $admin = User::factory()->create();
    $admin->givePermissionTo(Permission::SiteSettingsEdit->value);
    $this->actingAs($admin);
    Role::findOrCreate('Part Reviewer');
});

it('adds a forum group row', function () {
    $component = Livewire::test(LibrarySettingsPage::class)
        ->callAction(TestAction::make('add')->schemaComponent('forum_role_groups'))
        ->assertHasNoErrors();

    expect($component->get('data.forum_role_groups'))->toHaveCount(1);
});

it('saves the forum groups mapped to library roles', function () {
    Http::fake(['https://forums.test/groups/PTReview.json' => Http::response(['group' => ['id' => 12]])]);

    Livewire::test(LibrarySettingsPage::class)
        ->fillForm(['forum_role_groups' => [['group' => 'PTReview', 'roles' => ['Part Reviewer']]]])
        ->call('saveSettings')
        ->assertHasNoFormErrors();

    expect(app(LibrarySettings::class)->refresh()->forum_role_groups)
        ->toBe([['group' => 'PTReview', 'roles' => ['Part Reviewer']]]);
});

it('rejects a forum group the forum does not have', function () {
    $before = app(LibrarySettings::class)->forum_role_groups;
    Http::fake(['https://forums.test/groups/Missing.json' => Http::response(['errors' => ['not found']], 404)]);

    Livewire::test(LibrarySettingsPage::class)
        ->fillForm(['forum_role_groups' => [['group' => 'Missing', 'roles' => ['Part Reviewer']]]])
        ->call('saveSettings')
        ->assertHasFormErrors();

    expect(app(LibrarySettings::class)->refresh()->forum_role_groups)->toBe($before);
});
