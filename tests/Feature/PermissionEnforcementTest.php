<?php

use App\Enums\Permission;
use App\Livewire\Dashboard\Admin\Pages\DocumentEditPage;
use App\Livewire\Dashboard\Admin\Pages\LibrarySettingsPage;
use App\Livewire\Dashboard\Admin\Pages\ReviewSummaryManagePage;
use App\Livewire\Dashboard\Admin\Pages\RoleManagePage;
use App\Livewire\Dashboard\Admin\Pages\UserManagePage;
use App\Enums\VoteType;
use App\Livewire\Part\Show;
use App\Livewire\Release\Create;
use App\Models\Part\Part;
use App\Models\User;
use App\Models\Vote;
use App\Settings\LibrarySettings;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
});

function signInWith(Permission ...$permissions): User
{
    $user = User::factory()->create(['ca_confirm' => true]);
    $user->givePermissionTo($permissions);
    test()->actingAs($user);

    return $user;
}

it('rejects updates to an open page once the permission is taken away', function (string $page, Permission $permission) {
    $user = signInWith($permission);
    $component = Livewire::test($page)->assertOk();

    $user->syncPermissions([]);

    $component->call('$refresh')->assertForbidden();
})->with([
    'admin table page' => [ReviewSummaryManagePage::class, Permission::ReviewSummaryManage],
    'library settings' => [LibrarySettingsPage::class, Permission::SiteSettingsEdit],
    'document editor' => [DocumentEditPage::class, Permission::DocumentManage],
    'release creation' => [Create::class, Permission::PartReleaseCreate],
]);

it('does not save library settings once the permission is taken away', function () {
    $user = signInWith(Permission::SiteSettingsEdit);
    $component = Livewire::test(LibrarySettingsPage::class)->fillForm(['tracker_locked' => true]);

    $user->syncPermissions([]);

    $component->call('saveSettings')->assertForbidden();
    expect(app(LibrarySettings::class)->refresh()->tracker_locked)->toBeFalse();
});

it('only lets Super Admins give a user the Super Admin role', function () {
    $superAdminRole = Role::findByName('Super Admin');
    $target = User::factory()->create();
    $target->assignRole(Role::findOrCreate('Part Author'));
    $edit = TestAction::make('edit')->table($target);

    signInWith(Permission::UserAdd, Permission::UserUpdate);
    Livewire::test(UserManagePage::class)->callAction($edit, ['roles' => [$superAdminRole->id]])->assertHasFormErrors(['roles.0']);
    expect($target->refresh()->hasRole('Super Admin'))->toBeFalse();

    $this->actingAs(User::firstWhere('name', 'admin'));
    Livewire::test(UserManagePage::class)->callAction($edit, ['roles' => [$superAdminRole->id]])->assertHasNoFormErrors();
    expect($target->refresh()->hasRole('Super Admin'))->toBeTrue();
});

it('does not let a user with every permission create a Super Admin', function () {
    signInWith(...Permission::cases());

    Livewire::test(UserManagePage::class)
        ->callAction(TestAction::make('create')->table(), [
            'name' => 'newadmin',
            'realname' => 'New Admin',
            'email' => 'newadmin@example.test',
            'roles' => [Role::findByName('Super Admin')->id],
        ])
        ->assertHasFormErrors(['roles.0']);

    expect(User::where('name', 'newadmin')->exists())->toBeFalse();
});

it('only lets Super Admins edit or delete a Super Admin', function () {
    $superAdmin = User::factory()->create()->assignRole('Super Admin');
    $editor = signInWith(...Permission::cases());

    expect($editor->can('update', $superAdmin))->toBeFalse()
        ->and($editor->can('delete', $superAdmin))->toBeFalse()
        ->and($editor->can('update', User::factory()->create()))->toBeTrue()
        ->and(User::firstWhere('name', 'admin')->can('update', $superAdmin))->toBeTrue();
});

it('lets a user with only the add permission add users', function () {
    signInWith(Permission::UserAdd);

    Livewire::test(UserManagePage::class)->assertActionVisible(TestAction::make('create')->table());
});

it('keeps email addresses from user managers who may not view them', function () {
    $editor = signInWith(Permission::UserAdd, Permission::UserUpdate);
    $target = User::factory()->create(['email' => 'hidden@example.test']);
    $target->assignRole(Role::findOrCreate('Part Author'));
    $edit = TestAction::make('edit')->table($target);

    $component = Livewire::test(UserManagePage::class)->mountAction($edit)->assertDontSee('hidden@example.test');
    expect(json_encode($component->snapshot))->not->toContain('hidden@example.test');

    Livewire::test(UserManagePage::class)
        ->callAction($edit, ['realname' => 'New Name', 'email' => 'taken@example.test'])
        ->assertHasNoFormErrors();
    expect($target->refresh())->realname->toBe('New Name')->email->toBe('hidden@example.test');

    $editor->givePermissionTo(Permission::UserViewEmail);
    Livewire::test(UserManagePage::class)->callAction($edit, ['email' => 'new@example.test'])->assertHasNoFormErrors();
    expect($target->refresh()->email)->toBe('new@example.test');
});

it('only lets Super Admins change the Super Admin role', function () {
    $superAdminRole = Role::findByName('Super Admin');
    $plain = Role::findOrCreate('Plain');

    signInWith(...Permission::cases());
    Livewire::test(RoleManagePage::class)
        ->assertActionHidden(TestAction::make('edit')->table($superAdminRole))
        ->assertActionHidden(TestAction::make('delete')->table($superAdminRole))
        ->assertActionVisible(TestAction::make('edit')->table($plain));

    $this->actingAs(User::firstWhere('name', 'admin'));
    Livewire::test(RoleManagePage::class)->assertActionVisible(TestAction::make('edit')->table($superAdminRole));
});

it('only offers delete for roles no user has', function () {
    $unused = Role::findOrCreate('Unused');
    $used = Role::findOrCreate('Used');
    User::factory()->create()->assignRole($used);
    signInWith(Permission::RoleManage);

    Livewire::test(RoleManagePage::class)
        ->assertActionVisible(TestAction::make('delete')->table($unused))
        ->assertActionHidden(TestAction::make('delete')->table($used));
});

it('keeps Horizon from users who can only view the admin dashboard', function () {
    $viewer = signInWith(Permission::AdminDashboardView);
    expect(Gate::forUser($viewer)->allows('viewHorizon'))->toBeFalse();
    $this->get('/horizon/api/stats')->assertForbidden();

    $viewer->givePermissionTo(Permission::HorizonView);
    expect(Gate::forUser($viewer->refresh())->allows('viewHorizon'))->toBeTrue();
});

it('only offers a new category in the document editor to users who manage categories', function () {
    $user = signInWith(Permission::DocumentManage);
    $create = TestAction::make('createOption')->schemaComponent('document_category_id');

    Livewire::test(DocumentEditPage::class)->assertActionHidden($create);

    $user->givePermissionTo(Permission::DocumentCategoryManage);
    Livewire::test(DocumentEditPage::class)->assertActionVisible($create);
});

it('tells contributors who have not accepted the contributor agreement', function (array $permissions, bool $confirmed, bool $warned) {
    $user = User::factory()->create(['ca_confirm' => $confirmed]);
    $user->givePermissionTo($permissions);

    $response = $this->actingAs($user)->get(route('tracker.main'))->assertOk();

    $warned
        ? $response->assertSee('You have not accepted the current Contributor')
        : $response->assertDontSee('You have not accepted the current Contributor');
})->with([
    'unconfirmed submitter' => [[Permission::PartSubmitRegular], false, true],
    'confirmed submitter' => [[Permission::PartSubmitRegular], true, false],
    'no contributor permission' => [[], false, false],
]);

it('does not let parts be flagged while the tracker is locked', function (Permission $permission, string $action, string $column) {
    signInWith($permission);
    $part = Part::factory()->unofficial()->withBody()->create([$column => false]);

    Livewire::test(Show::class, ['part' => $part])->assertActionVisible($action);

    $settings = app(LibrarySettings::class);
    $settings->tracker_locked = true;
    $settings->save();

    Livewire::test(Show::class, ['part' => $part])->assertActionHidden($action);
})->with([
    'manual hold' => [Permission::PartFlagManualHold, 'manualHold', 'manual_hold_flag'],
    'deletion' => [Permission::PartFlagDelete, 'flagForDelete', 'delete_flag'],
]);

it('holds Super Admins to the vote rules while giving them every vote permission', function () {
    $admin = User::firstWhere('name', 'admin');
    $unofficial = Part::factory()->unofficial()->create();
    $official = Part::factory()->official()->create();

    expect($admin->can('voteAny', [Vote::class, $unofficial]))->toBeTrue()
        ->and($admin->can('vote', [Vote::class, $unofficial, VoteType::AdminReview]))->toBeTrue()
        ->and($admin->can('vote', [Vote::class, $unofficial, VoteType::CancelVote]))->toBeFalse()
        ->and($admin->can('voteAny', [Vote::class, $official]))->toBeFalse()
        ->and($admin->can('vote', [Vote::class, $official, VoteType::Certify]))->toBeFalse()
        ->and($admin->can('allCertify', [Vote::class, $official]))->toBeFalse()
        ->and($admin->can('allAdmin', [Vote::class, $official]))->toBeFalse()
        ->and($admin->can('update', $official))->toBeTrue();
});

it('lets nobody but a protected user modify their account', function () {
    config(['ldraw.protected_users' => ['Guarded']]);
    $protected = User::factory()->create(['name' => 'guarded'])->assignRole('Super Admin');
    $ordinary = User::factory()->create()->assignRole('Super Admin');
    $editProtected = TestAction::make('edit')->table($protected);

    $this->actingAs(User::firstWhere('name', 'admin'));
    expect(Gate::allows('update', $protected))->toBeFalse()
        ->and(Gate::allows('delete', $protected))->toBeFalse();
    Livewire::test(UserManagePage::class)
        ->assertActionHidden($editProtected)
        ->assertActionVisible(TestAction::make('edit')->table($ordinary));

    $this->actingAs($protected);
    Livewire::test(UserManagePage::class)
        ->callAction($editProtected, ['realname' => 'Own Change'])
        ->assertHasNoFormErrors();
    expect($protected->refresh()->realname)->toBe('Own Change');
});

it('reads the protected users from a comma separated env value', function (string $value, array $expected) {
    $previous = $_SERVER['PROTECTED_USERS'] ?? null;
    $_SERVER['PROTECTED_USERS'] = $value;

    try {
        expect((require config_path('ldraw.php'))['protected_users'])->toBe($expected);
    } finally {
        if (is_null($previous)) {
            unset($_SERVER['PROTECTED_USERS']);
        } else {
            $_SERVER['PROTECTED_USERS'] = $previous;
        }
    }
})->with([
    'several with spaces' => ['orion, some.user ,', ['orion', 'some.user']],
    'blank' => ['', []],
]);
