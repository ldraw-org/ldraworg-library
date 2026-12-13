<?php

use App\Enums\EventType;
use App\Jobs\RefreshForumActivity;
use App\Jobs\SyncForumGroups;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use App\Models\Part\Part;
use App\Models\User;
use App\Settings\LibrarySettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'ldraw.discourse.url' => 'https://forums.test',
        'ldraw.discourse.api_key' => 'test-key',
        'ldraw.discourse.api_username' => 'ldraw-library',
        'ldraw.discourse.linked_users_group' => 'library_users',
    ]);
    Http::preventStrayRequests();
});

it('updates linked users from the members of the linked users group without writing to the forum', function () {
    app()['env'] = 'production';
    User::factory()->create(['forum_user_id' => 5, 'forum_username' => 'not.yet.a.member']);
    $renamed = User::factory()->create(['forum_user_id' => 3, 'forum_username' => 'old.name']);
    $active = User::factory()->create(['forum_user_id' => 2, 'forum_username' => 'active', 'forum_last_seen_at' => '2026-12-01 08:00:00']);
    $hidden = User::factory()->create(['forum_user_id' => 4, 'forum_username' => 'hidden', 'forum_last_seen_at' => '2026-12-01 08:00:00']);
    $owner = User::factory()->create(['forum_user_id' => 6, 'forum_username' => 'owner']);
    $unlinked = User::factory()->create();
    Http::fake([
        'https://forums.test/groups/library_users/members.json*' => Http::response([
            'members' => [
                ['id' => 6, 'username' => 'owner', 'last_seen_at' => '2026-12-12T10:00:00Z'],
                ['id' => 3, 'username' => 'new.name', 'last_seen_at' => '2026-12-12T11:00:00Z'],
                ['id' => 2, 'username' => 'active', 'last_seen_at' => '2026-12-12T08:55:00Z'],
                ['id' => 4, 'username' => 'hidden'],
                ['id' => 9, 'username' => 'no.longer.linked'],
                ['id' => 1, 'username' => 'ldraw-library', 'last_seen_at' => '2026-12-12T12:00:00Z'],
            ],
            'owners' => [['id' => 1, 'username' => 'ldraw-library'], ['id' => 6, 'username' => 'owner']],
        ]),
    ]);

    RefreshForumActivity::dispatch();

    expect($owner->refresh()->forum_last_seen_at)->toEqual(CarbonImmutable::parse('2026-12-12 10:00:00'));
    expect($renamed->refresh())
        ->forum_username->toBe('new.name')
        ->forum_last_seen_at->toEqual(CarbonImmutable::parse('2026-12-12 11:00:00'));
    expect($active->refresh()->forum_last_seen_at)->toEqual(CarbonImmutable::parse('2026-12-12 08:55:00'));
    expect($hidden->refresh()->forum_last_seen_at)->toEqual(CarbonImmutable::parse('2026-12-01 08:00:00'));
    expect($unlinked->refresh()->forum_user_id)->toBeNull();
    Http::assertSentCount(1);
});

it('adds linked users missing from the linked users group and removes members no longer linked', function () {
    app()['env'] = 'production';
    User::factory()->create(['forum_user_id' => 1, 'forum_username' => 'member']);
    User::factory()->create(['forum_user_id' => 2, 'forum_username' => 'newly.linked']);
    Http::fake([
        'https://forums.test/groups/library_users/members.json*' => Http::response([
            'members' => [
                ['id' => 1, 'username' => 'member'],
                ['id' => 9, 'username' => 'unlinked'],
                ['id' => 50, 'username' => 'ldraw-library'],
            ],
            'owners' => [['id' => 50, 'username' => 'ldraw-library']],
        ]),
        'https://forums.test/groups/library_users.json' => Http::response(['group' => ['id' => 41]]),
        'https://forums.test/groups/41/members.json' => Http::response(['success' => 'OK']),
    ]);

    SyncForumGroups::dispatch();

    Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT' && $request['user_ids'] === '2');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE' && $request['user_ids'] === '9');
    Http::assertSentCount(4);
});

it('adds linked users holding a mapped role to the forum group without removing anyone', function () {
    app()['env'] = 'production';
    $settings = app(LibrarySettings::class);
    $settings->forum_role_groups = [['group' => 'PTReview', 'roles' => ['Part Reviewer', 'Senior Reviewer']]];
    $settings->save();
    User::factory()->create(['forum_user_id' => 2])->assignRole(Role::findOrCreate('Part Reviewer'));
    User::factory()->create(['forum_user_id' => 3])->assignRole(Role::findOrCreate('Senior Reviewer'));
    User::factory()->create()->assignRole(Role::findOrCreate('Part Reviewer'));
    User::factory()->create(['forum_user_id' => 4])->assignRole(Role::findOrCreate('Part Author'));
    Http::fake([
        'https://forums.test/groups/library_users/members.json*' => Http::response(['members' => [
            ['id' => 2, 'username' => 'u2'], ['id' => 3, 'username' => 'u3'], ['id' => 4, 'username' => 'u4'],
        ]]),
        'https://forums.test/groups/PTReview/members.json*' => Http::response(['members' => [
            ['id' => 3, 'username' => 'u3'], ['id' => 8, 'username' => 'added.by.forum.admin'],
        ]]),
        'https://forums.test/groups/PTReview.json' => Http::response(['group' => ['id' => 12]]),
        'https://forums.test/groups/12/members.json' => Http::response(['success' => 'OK']),
    ]);

    SyncForumGroups::dispatch();

    Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT' && $request['user_ids'] === '2');
    Http::assertNotSent(fn (Request $request): bool => $request->method() === 'DELETE');
});

it('logs a mapped forum group that fails and still syncs the others', function () {
    app()['env'] = 'production';
    Log::spy();
    $settings = app(LibrarySettings::class);
    $settings->forum_role_groups = [
        ['group' => 'Renamed', 'roles' => ['Part Author']],
        ['group' => 'PTSubmit', 'roles' => ['Part Author']],
    ];
    $settings->save();
    User::factory()->create(['forum_user_id' => 2])->assignRole(Role::findOrCreate('Part Author'));
    Http::fake([
        'https://forums.test/groups/library_users/members.json*' => Http::response(['members' => [['id' => 2, 'username' => 'u2']]]),
        'https://forums.test/groups/Renamed/members.json*' => Http::response(['errors' => ['not found']], 404),
        'https://forums.test/groups/PTSubmit/members.json*' => Http::response(['members' => []]),
        'https://forums.test/groups/PTSubmit.json' => Http::response(['group' => ['id' => 13]]),
        'https://forums.test/groups/13/members.json' => Http::response(['success' => 'OK']),
    ]);

    SyncForumGroups::dispatch();

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message): bool => str_contains($message, 'Renamed'));
    Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT' && $request->url() === 'https://forums.test/groups/13/members.json');
});

it('skips the forum sync when the forum api is not configured', function () {
    config(['ldraw.discourse.api_key' => null]);
    Http::fake();

    RefreshForumActivity::dispatch();
    SyncForumGroups::dispatch();

    Http::assertNothingSent();
});

it('refreshes forum activity hourly and only syncs forum groups when the library changes a user', function () {
    $jobs = collect(app(Schedule::class)->events())->map(fn (Event $event): array => [$event->description, $event->expression]);

    expect($jobs)->toContain([RefreshForumActivity::class, '0 * * * *'])
        ->and($jobs->pluck(0))->not->toContain(SyncForumGroups::class);
});

it('links a linked author in the event list to a forum private message', function () {
    $part = Part::factory()->create(['filename' => 'parts/3001.dat']);
    $linked = User::factory()->create(['realname' => 'Linked Author', 'forum_username' => 'linked.author']);
    $unlinked = User::factory()->create(['realname' => 'Unlinked Author']);
    $linkedEvent = $part->events()->create(['event_type' => EventType::Comment, 'user_id' => $linked->id, 'comment' => 'Hi']);
    $unlinkedEvent = $part->events()->create(['event_type' => EventType::Comment, 'user_id' => $unlinked->id, 'comment' => 'Hi']);

    $view = fn ($event) => $this->blade('<x-event.list.item :$event :$part />', ['event' => $event, 'part' => $part]);

    $view($linkedEvent)->assertSee(
        'href="https://forums.test/new-message?username=linked.author&amp;title=Regarding%20Parts%20Tracker%20file%20parts%2F3001.dat"',
        false
    );
    $view($unlinkedEvent)->assertDontSee('new-message', false);
});
