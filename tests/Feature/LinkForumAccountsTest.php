<?php

use App\Jobs\SyncForumGroups;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'ldraw.discourse.url' => 'https://forums.test',
        'ldraw.discourse.api_key' => 'test-key',
        'ldraw.discourse.api_username' => 'ldraw-library',
    ]);
    Http::preventStrayRequests();
    Queue::fake([SyncForumGroups::class]);
});

/**
 * Fakes the forum with these responses; any other account is not found and any other search finds no one,
 * such as for the seeded admin user.
 *
 * @param array<string, mixed> $responses
 */
function fakeForum(array $responses): void
{
    Http::fake($responses + [
        'https://forums.test/u/search/users.json*' => Http::response(['users' => []]),
        'https://forums.test/u/*' => Http::response(['errors' => ['not found']], 404),
    ]);
}

/**
 * @param array<string, mixed> $fields
 */
function forumAccount(int $id, string $username, string $name, array $fields = []): array
{
    return ['user' => ['id' => $id, 'username' => $username, 'name' => $name, ...$fields]];
}

it('links a user to the forum account named the way the import named it', function (string $name, string $forumUsername) {
    Sleep::fake();
    $user = User::factory()->create(['name' => $name, 'realname' => 'Jane Doe', 'mybb_user_id' => 10]);
    fakeForum(["https://forums.test/u/{$forumUsername}.json" => Http::response(
        forumAccount(77, $forumUsername, 'Jane Doe', ['last_seen_at' => '2026-12-10T08:00:00Z'])
    )]);

    $this->artisan('lib:link-forum-accounts')
        ->expectsOutputToContain('Linked 1 users')
        ->assertSuccessful();

    expect($user->refresh())
        ->forum_user_id->toBe(77)
        ->forum_username->toBe($forumUsername)
        ->forum_last_seen_at->toEqual(CarbonImmutable::parse('2026-12-10 08:00:00'));
    Queue::assertPushed(SyncForumGroups::class);
})->with([
    'plain' => ['jane.doe', 'jane.doe'],
    'with spaces' => ['Jane  Doe', 'Jane_Doe'],
    'email address' => ['jane@example.com', 'jane'],
    'too long' => ['Resident_Evil_Mastermind', 'Resident_Evil_Master'],
    'invalid characters' => ["TheRoamin'Candle", 'TheRoamin_Candle'],
    'too short' => ['UR', 'UR1'],
    'accented' => ['Röder', 'Roder'],
    'repeated and trailing special characters' => ['jane__doe.', 'jane_doe'],
]);

it('trusts the MyBB uid over the display name when the forum makes it public', function () {
    Sleep::fake();
    $renamed = User::factory()->create(['name' => 'renamed', 'realname' => 'Old Name', 'mybb_user_id' => 10]);
    $impostor = User::factory()->create(['name' => 'impostor', 'realname' => 'Same Name', 'mybb_user_id' => 11]);
    fakeForum([
        'https://forums.test/u/renamed.json' => Http::response(forumAccount(77, 'renamed', 'New Name', ['custom_fields' => ['import_id' => '10']])),
        'https://forums.test/u/impostor.json' => Http::response(forumAccount(78, 'impostor', 'Same Name', ['custom_fields' => ['import_id' => '99']])),
        'https://forums.test/u/search/users.json*' => Http::response(['users' => []]),
    ]);

    $this->artisan('lib:link-forum-accounts')->assertSuccessful();

    expect($renamed->refresh()->forum_user_id)->toBe(77)
        ->and($impostor->refresh()->forum_user_id)->toBeNull();
});

it('finds a forum account by display name when the username has changed', function () {
    Sleep::fake();
    $user = User::factory()->create(['name' => 'old.login', 'realname' => 'Jane Doe']);
    fakeForum([
        'https://forums.test/u/old.login.json' => Http::response(['errors' => ['not found']], 404),
        'https://forums.test/u/search/users.json*' => Http::response(['users' => [
            ['id' => 77, 'username' => 'new.login', 'name' => 'Jane Doe'],
            ['id' => 78, 'username' => 'jane.other', 'name' => 'Jane Doe-Smith'],
        ]]),
        'https://forums.test/u/new.login.json' => Http::response(forumAccount(77, 'new.login', 'Jane Doe')),
    ]);

    $this->artisan('lib:link-forum-accounts')->assertSuccessful();

    expect($user->refresh())->forum_user_id->toBe(77)->forum_username->toBe('new.login');
});

it('leaves a user unlinked when several forum accounts have their name', function () {
    Sleep::fake();
    $user = User::factory()->create(['name' => 'gone', 'realname' => 'Jane Doe']);
    fakeForum([
        'https://forums.test/u/gone.json' => Http::response(['errors' => ['not found']], 404),
        'https://forums.test/u/search/users.json*' => Http::response(['users' => [
            ['id' => 77, 'username' => 'jane1', 'name' => 'Jane Doe'],
            ['id' => 78, 'username' => 'jane2', 'name' => 'Jane Doe'],
        ]]),
    ]);

    $this->artisan('lib:link-forum-accounts')
        ->expectsOutputToContain('several forum accounts have this name')
        ->assertSuccessful();

    expect($user->refresh()->forum_user_id)->toBeNull();
    Queue::assertNotPushed(SyncForumGroups::class);
});

it('does not link a forum account already linked to another user', function () {
    Sleep::fake();
    User::factory()->create(['name' => 'holder', 'forum_user_id' => 77, 'forum_username' => 'jane.doe']);
    $user = User::factory()->create(['name' => 'jane.doe', 'realname' => 'Jane Doe']);
    fakeForum(['https://forums.test/u/jane.doe.json' => Http::response(forumAccount(77, 'jane.doe', 'Jane Doe'))]);

    $this->artisan('lib:link-forum-accounts')
        ->expectsOutputToContain('already linked to holder')
        ->assertSuccessful();

    expect($user->refresh()->forum_user_id)->toBeNull();
});

it('only lists the accounts it would link on a dry run', function () {
    Sleep::fake();
    $user = User::factory()->create(['name' => 'jane.doe', 'realname' => 'Jane Doe']);
    fakeForum(['https://forums.test/u/jane.doe.json' => Http::response(forumAccount(77, 'jane.doe', 'Jane Doe'))]);

    $this->artisan('lib:link-forum-accounts', ['--dry-run' => true])
        ->expectsOutputToContain('Would link 1 users')
        ->assertSuccessful();

    expect($user->refresh()->forum_user_id)->toBeNull();
    Queue::assertNotPushed(SyncForumGroups::class);
});

it('refuses to run without the forum api', function () {
    config(['ldraw.discourse.api_key' => null]);
    Http::fake();

    $this->artisan('lib:link-forum-accounts')
        ->expectsOutputToContain('not configured')
        ->assertFailed();

    Http::assertNothingSent();
});
