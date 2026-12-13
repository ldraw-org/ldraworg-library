<?php

use App\Enums\EventType;
use App\Jobs\SyncForumActivity;
use App\Models\Part\Part;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'ldraw.discourse.url' => 'https://forums.test',
        'ldraw.discourse.api_key' => 'test-key',
        'ldraw.discourse.api_username' => 'system',
    ]);
    Http::preventStrayRequests();
});

it('links users to their imported forum accounts and lists the users left unlinked', function () {
    $imported = User::factory()->create(['mybb_user_id' => 10]);
    $alreadyLinked = User::factory()->create(['mybb_user_id' => 11, 'forum_user_id' => 500, 'forum_username' => 'kept']);
    $notImported = User::factory()->create(['mybb_user_id' => 12, 'name' => 'never_imported']);
    $csv = tempnam(sys_get_temp_dir(), 'forum-links');
    file_put_contents($csv, "10,201,new.name,2026-12-01T10:00:00Z\n11,202,other,\n99,203,ghost,\n");

    $this->artisan('lib:import-forum-links', ['file' => $csv])
        ->expectsOutputToContain('Linked 1 users')
        ->expectsOutputToContain('never_imported')
        ->assertSuccessful();

    expect($imported->refresh())
        ->forum_user_id->toBe(201)
        ->forum_username->toBe('new.name')
        ->forum_last_seen_at->toEqual(CarbonImmutable::parse('2026-12-01 10:00:00'));
    expect($alreadyLinked->refresh())->forum_user_id->toBe(500)->forum_username->toBe('kept');
    expect($notImported->refresh()->forum_user_id)->toBeNull();
    unlink($csv);
});

it('refuses a links file it cannot read', function () {
    $this->artisan('lib:import-forum-links', ['file' => '/no/such/file.csv'])
        ->expectsOutputToContain('Cannot read')
        ->assertFailed();
});

it('updates linked users seen on the forum since shortly before the newest stored activity', function () {
    $newest = User::factory()->create(['forum_user_id' => 1, 'forum_username' => 'newest', 'forum_last_seen_at' => '2026-12-12 09:00:00']);
    $justBefore = User::factory()->create(['forum_user_id' => 2, 'forum_username' => 'before', 'forum_last_seen_at' => '2026-12-12 08:00:00']);
    $renamed = User::factory()->create(['forum_user_id' => 3, 'forum_username' => 'old.name']);
    $unlinked = User::factory()->create();
    Http::fake([
        'https://forums.test/admin/users/list/active.json*' => Http::response([
            ['id' => 3, 'username' => 'new.name', 'last_seen_at' => '2026-12-12T11:00:00Z'],
            ['id' => 99, 'username' => 'not.linked', 'last_seen_at' => '2026-12-12T10:30:00Z'],
            ['id' => 2, 'username' => 'before', 'last_seen_at' => '2026-12-12T08:55:00Z'],
            ['id' => 1, 'username' => 'newest', 'last_seen_at' => '2026-12-12T08:45:00Z'],
        ]),
    ]);

    SyncForumActivity::dispatch();

    expect($renamed->refresh())
        ->forum_username->toBe('new.name')
        ->forum_last_seen_at->toEqual(CarbonImmutable::parse('2026-12-12 11:00:00'));
    expect($justBefore->refresh()->forum_last_seen_at)->toEqual(CarbonImmutable::parse('2026-12-12 08:55:00'));
    expect($newest->refresh()->forum_last_seen_at)->toEqual(CarbonImmutable::parse('2026-12-12 09:00:00'));
    expect($unlinked->refresh()->forum_user_id)->toBeNull();
    Http::assertSent(fn (Request $request): bool => $request['order'] === 'seen');
});

it('skips the forum activity sync when the forum api is not configured', function () {
    config(['ldraw.discourse.api_key' => null]);
    Http::fake();

    SyncForumActivity::dispatch();

    Http::assertNothingSent();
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
