<?php

use App\Enums\Permission;
use App\Jobs\SyncForumAccounts;
use App\Livewire\Dashboard\Admin\Pages\UserManagePage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Livewire\Features\SupportTesting\Testable;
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
    $admin->givePermissionTo([Permission::UserAdd->value, Permission::UserUpdate->value]);
    $this->actingAs($admin);

    $this->user = User::factory()->create();
    $this->user->assignRole(Role::findOrCreate('Part Author'));
});

function editUser(User $user, array $data): Testable
{
    Queue::fake([SyncForumAccounts::class]);

    return Livewire::test(UserManagePage::class)->callAction(TestAction::make('edit')->table($user), $data);
}

function forumUsernameField(Testable $form): Select
{
    return $form->instance()->getSchema('mountedActionSchema0')->getFlatFields(withHidden: true)['forum_username'];
}

it('links a user to the forum account picked without changing their names', function () {
    $this->user->update(['name' => 'library.name', 'realname' => 'Library Name']);
    Http::fake(['https://forums.test/u/orion.json' => Http::response(['user' => [
        'id' => 77,
        'username' => 'Orion',
        'name' => 'Forum Name',
        'last_seen_at' => '2026-12-10T08:00:00Z',
    ]])]);

    editUser($this->user, ['forum_username' => 'orion'])->assertHasNoFormErrors();

    expect($this->user->refresh())
        ->forum_user_id->toBe(77)
        ->forum_username->toBe('Orion')
        ->forum_last_seen_at->toEqual(CarbonImmutable::parse('2026-12-10 08:00:00'))
        ->name->toBe('library.name')
        ->realname->toBe('Library Name');
});

it('queues a forum sync after saving a user', function () {
    Http::fake();

    editUser($this->user, ['realname' => 'New Name'])->assertHasNoFormErrors();

    Queue::assertPushed(SyncForumAccounts::class);
});

it('offers the forum accounts matching a search that are not linked to a user', function () {
    User::factory()->create(['forum_user_id' => 79, 'forum_username' => 'janet']);
    Http::fake(['https://forums.test/u/search/users.json*' => Http::response(['users' => [
        ['id' => 77, 'username' => 'jane.doe', 'name' => 'Jane Doe'],
        ['id' => 78, 'username' => 'jan', 'name' => ''],
        ['id' => 79, 'username' => 'janet', 'name' => 'Janet'],
    ]])]);
    $form = Livewire::test(UserManagePage::class)->mountAction(TestAction::make('edit')->table($this->user));

    $results = forumUsernameField($form)->getSearchResults('ja');

    expect($results)->toBe(['jane.doe' => 'jane.doe (Jane Doe)', 'jan' => 'jan']);
});

it('does not search the forum for fewer than two characters', function () {
    Http::fake();
    $form = Livewire::test(UserManagePage::class)->mountAction(TestAction::make('edit')->table($this->user));

    $results = forumUsernameField($form)->getSearchResults('j');

    expect($results)->toBe([]);
    Http::assertNothingSent();
});

it('fills a new user\'s names from the forum account picked', function () {
    $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
    Http::fake([
        'https://forums.test/u/jane.doe.json' => Http::response(['user' => ['id' => 77, 'username' => 'jane.doe', 'name' => 'Jane Doe']]),
    ]);

    Livewire::test(UserManagePage::class)
        ->mountAction(TestAction::make('create')->table())
        ->fillForm(['forum_username' => 'jane.doe'])
        ->assertSchemaStateSet(['name' => 'jane.doe', 'realname' => 'Jane Doe']);
});

it('rejects a forum username that has no forum account', function () {
    Http::fake(['https://forums.test/u/nobody.json' => Http::response(['errors' => ['not found']], 404)]);

    editUser($this->user, ['forum_username' => 'nobody'])->assertHasFormErrors(['forum_username']);

    expect($this->user->refresh()->forum_user_id)->toBeNull();
});

it('rejects a forum account already linked to another user', function () {
    User::factory()->create(['forum_user_id' => 77, 'forum_username' => 'Orion']);
    Http::fake(['https://forums.test/u/orion.json' => Http::response(['user' => ['id' => 77, 'username' => 'Orion']])]);

    editUser($this->user, ['forum_username' => 'orion'])->assertHasFormErrors(['forum_username']);

    expect($this->user->refresh()->forum_user_id)->toBeNull();
});

it('rejects a forum username when the forum cannot be reached', function () {
    Sleep::fake();
    Http::fake(['https://forums.test/u/orion.json' => Http::response('Bad gateway', 502)]);

    editUser($this->user, ['forum_username' => 'orion'])->assertHasFormErrors(['forum_username']);

    expect($this->user->refresh()->forum_user_id)->toBeNull();
});

it('saves a user without asking the forum when the forum username is unchanged', function () {
    $this->user->update(['forum_user_id' => 77, 'forum_username' => 'Orion']);
    Http::fake();

    editUser($this->user, ['forum_username' => 'orion', 'realname' => 'New Name'])->assertHasNoFormErrors();

    expect($this->user->refresh())
        ->realname->toBe('New Name')
        ->forum_user_id->toBe(77)
        ->forum_username->toBe('Orion');
    Http::assertNothingSent();
});

it('unlinks the forum account when the forum username is cleared', function () {
    $this->user->update(['forum_user_id' => 77, 'forum_username' => 'Orion', 'forum_last_seen_at' => now()]);
    Http::fake();

    editUser($this->user, ['forum_username' => ''])->assertHasNoFormErrors();

    expect($this->user->refresh())
        ->forum_user_id->toBeNull()
        ->forum_username->toBeNull()
        ->forum_last_seen_at->toBeNull();
});
