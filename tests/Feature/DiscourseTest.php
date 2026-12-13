<?php

use App\Services\External\Discourse;
use App\Services\External\DiscourseRequestFailed;
use App\Services\External\DiscourseUser;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

beforeEach(function () {
    config([
        'ldraw.discourse.url' => 'https://forums.test',
        'ldraw.discourse.api_key' => 'test-key',
        'ldraw.discourse.api_username' => 'system',
    ]);
    Http::preventStrayRequests();
});

/**
 * @return array<int, array{id: int, username: string, last_seen_at: string}>
 */
function forumUserRows(int $count, int $firstId, string $lastSeenAt): array
{
    return array_map(
        fn (int $id): array => ['id' => $id, 'username' => "user{$id}", 'last_seen_at' => $lastSeenAt],
        range($firstId, $firstId + $count - 1)
    );
}

it('finds a forum user by username with the api credentials', function () {
    Http::fake([
        'https://forums.test/u/orion.p.json' => Http::response(['user' => [
            'id' => 42,
            'username' => 'orion.p',
            'last_seen_at' => '2026-12-01T10:00:00.000Z',
        ]]),
    ]);

    $user = app(Discourse::class)->findUser('orion.p');

    expect($user)->toEqual(new DiscourseUser(42, 'orion.p', CarbonImmutable::parse('2026-12-01T10:00:00.000Z')));
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Api-Key', 'test-key')
        && $request->hasHeader('Api-Username', 'system'));
});

it('returns null for a username the forum does not have', function () {
    Http::fake(['https://forums.test/u/nobody.json' => Http::response(['errors' => ['not found']], 404)]);

    expect(app(Discourse::class)->findUser('nobody'))->toBeNull();
});

it('gets a forum user by id and returns null for an unknown id', function () {
    Http::fake([
        'https://forums.test/admin/users/42.json' => Http::response(['id' => 42, 'username' => 'orion.p', 'last_seen_at' => null]),
        'https://forums.test/admin/users/43.json' => Http::response(['errors' => ['not found']], 404),
    ]);

    $discourse = app(Discourse::class);

    expect($discourse->getUser(42))->toEqual(new DiscourseUser(42, 'orion.p'))
        ->and($discourse->getUser(43))->toBeNull();
});

it('searches forum users by username or name', function () {
    Http::fake(['https://forums.test/u/search/users.json*' => Http::response(['users' => [
        ['id' => 77, 'username' => 'jane.doe', 'name' => 'Jane Doe', 'avatar_template' => '/a.png'],
        ['id' => 78, 'username' => 'jim', 'name' => '', 'avatar_template' => '/b.png'],
    ]])]);

    $users = app(Discourse::class)->searchUsers('ja', 80);

    expect($users->all())->toEqual([new DiscourseUser(77, 'jane.doe', name: 'Jane Doe'), new DiscourseUser(78, 'jim')]);
    Http::assertSent(fn (Request $request): bool => $request['term'] === 'ja' && $request['limit'] === 50);
});

it('gets the email of a forum account and returns null for an unknown account', function () {
    Http::fake([
        'https://forums.test/u/jane.doe/emails.json' => Http::response(['email' => 'jane@example.test', 'secondary_emails' => []]),
        'https://forums.test/u/nobody/emails.json' => Http::response(['errors' => ['not found']], 404),
    ]);

    $discourse = app(Discourse::class);

    expect($discourse->userEmail('jane.doe'))->toBe('jane@example.test')
        ->and($discourse->userEmail('nobody'))->toBeNull();
});

it('pages through recently seen users until one was seen before the cutoff', function () {
    Http::fake([
        'https://forums.test/admin/users/list/active.json*' => Http::sequence()
            ->push(forumUserRows(100, 1, '2026-12-10T12:00:00Z'))
            ->push([
                ['id' => 101, 'username' => 'user101', 'last_seen_at' => '2026-12-10T08:00:00Z'],
                ['id' => 102, 'username' => 'user102', 'last_seen_at' => '2026-12-09T23:59:59Z'],
                ['id' => 103, 'username' => 'user103', 'last_seen_at' => '2026-12-09T20:00:00Z'],
            ])
            ->push(forumUserRows(100, 200, '2026-12-10T12:00:00Z')),
    ]);

    $users = app(Discourse::class)->usersSeenSince(CarbonImmutable::parse('2026-12-10T00:00:00Z'));

    expect($users->pluck('id')->all())->toBe(range(1, 101));
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => $request['order'] === 'seen' && $request['page'] === 2);
});

it('stops listing recently seen users at a short page or a user never seen', function () {
    Http::fake([
        'https://forums.test/admin/users/list/active.json*' => Http::response([
            ['id' => 1, 'username' => 'user1', 'last_seen_at' => '2026-12-10T12:00:00Z'],
            ['id' => 2, 'username' => 'user2', 'last_seen_at' => null],
            ['id' => 3, 'username' => 'user3', 'last_seen_at' => '2026-12-10T12:00:00Z'],
        ]),
    ]);

    $users = app(Discourse::class)->usersSeenSince(CarbonImmutable::parse('2026-12-10T00:00:00Z'));

    expect($users->pluck('id')->all())->toBe([1]);
    Http::assertSentCount(1);
});

it('looks up a group id by name and returns null for an unknown group', function () {
    Http::fake([
        'https://forums.test/groups/part_authors.json' => Http::response(['group' => ['id' => 41, 'name' => 'part_authors']]),
        'https://forums.test/groups/missing.json' => Http::response(['errors' => ['not found']], 404),
    ]);

    $discourse = app(Discourse::class);

    expect($discourse->groupId('part_authors'))->toBe(41)
        ->and($discourse->groupId('missing'))->toBeNull();
});

it('pages through every member of a group', function () {
    Http::fake([
        'https://forums.test/groups/part_authors/members.json*' => Http::sequence()
            ->push(['members' => forumUserRows(1000, 1, '2026-12-10T12:00:00Z')])
            ->push(['members' => forumUserRows(2, 1001, '2026-12-10T12:00:00Z')]),
    ]);

    $members = app(Discourse::class)->groupMembers('part_authors');

    expect($members)->toHaveCount(1002);
    Http::assertSent(fn (Request $request): bool => $request['limit'] === 1000 && $request['offset'] === 1000);
});

it('adds group members in batches of 1000', function () {
    app()['env'] = 'production';
    Http::fake(['https://forums.test/admin/groups/41/members.json' => Http::response(['success' => 'OK'])]);

    app(Discourse::class)->addGroupMembers(41, range(1, 1001));

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT' && $request['user_ids'] === '1001');
});

it('treats adding users who are all already members as done', function () {
    app()['env'] = 'production';
    Http::fake([
        'https://forums.test/admin/groups/41/members.json' => Http::response(['errors' => ['user1 is already a member']], 422),
    ]);

    app(Discourse::class)->addGroupMembers(41, [1]);

    Http::assertSentCount(1);
});

it('removes group members', function () {
    app()['env'] = 'production';
    Http::fake(['https://forums.test/admin/groups/41/members.json' => Http::response(['success' => 'OK'])]);

    app(Discourse::class)->removeGroupMembers(41, [5, 7]);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE' && $request['user_ids'] === '5,7');
});

it('skips forum writes outside production', function () {
    Log::spy();
    Http::fake();

    $discourse = app(Discourse::class);
    $discourse->addGroupMembers(41, [5]);
    $discourse->removeGroupMembers(41, [7]);

    Http::assertNothingSent();
    Log::shouldHaveReceived('info')->twice();
});

it('throws when the forum rejects a request', function () {
    Http::fake(['https://forums.test/admin/users/42.json' => Http::response(['errors' => ['invalid access']], 403)]);

    app(Discourse::class)->getUser(42);
})->throws(DiscourseRequestFailed::class, 'HTTP 403');

it('connects to the internal ip while keeping the forum hostname', function () {
    config(['ldraw.discourse.internal_ip' => '10.0.0.5']);
    $resolve = null;
    Http::fake(['https://forums.test/groups/part_authors.json' => function (Request $request, array $options) use (&$resolve) {
        $resolve = $options['curl'][CURLOPT_RESOLVE] ?? null;
        return Http::response(['group' => ['id' => 41]]);
    }]);

    app(Discourse::class)->groupId('part_authors');

    expect($resolve)->toBe(['forums.test:443:10.0.0.5']);
});

it('resolves the forum hostname normally without an internal ip', function () {
    $options = null;
    Http::fake(['https://forums.test/groups/part_authors.json' => function (Request $request, array $sent) use (&$options) {
        $options = $sent;
        return Http::response(['group' => ['id' => 41]]);
    }]);

    app(Discourse::class)->groupId('part_authors');

    expect($options)->not->toHaveKey('curl');
});

it('waits for the Retry-After time before retrying a rate limited request', function () {
    Sleep::fake();
    Http::fake([
        'https://forums.test/groups/part_authors.json' => Http::sequence()
            ->push(['errors' => ['slow down']], 429, ['Retry-After' => '5'])
            ->push(['group' => ['id' => 41]]),
    ]);

    $groupId = app(Discourse::class)->groupId('part_authors');

    expect($groupId)->toBe(41);
    Sleep::assertSequence([Sleep::for(5)->seconds()]);
});

it('retries server errors and throws when they persist', function () {
    Sleep::fake();
    Http::fake(['https://forums.test/groups/part_authors.json' => Http::response('Bad gateway', 502)]);

    expect(fn () => app(Discourse::class)->groupId('part_authors'))
        ->toThrow(DiscourseRequestFailed::class, 'HTTP 502');
    Http::assertSentCount(3);
});

it('throws when the forum cannot be reached', function () {
    Sleep::fake();
    Http::fake(['https://forums.test/groups/part_authors.json' => Http::failedConnection()]);

    app(Discourse::class)->groupId('part_authors');
})->throws(DiscourseRequestFailed::class, 'Could not reach the forum');

it('refuses to call the forum without an api key', function () {
    config(['ldraw.discourse.api_key' => null]);
    Http::fake();

    expect(fn () => app(Discourse::class)->groupId('part_authors'))
        ->toThrow(DiscourseRequestFailed::class, 'not configured');
    Http::assertNothingSent();
});

it('builds a private message link without calling the forum', function () {
    Http::fake();

    $url = app(Discourse::class)->newMessageUrl('orion.p', 'Regarding Parts Tracker file parts/3001.dat');

    expect($url)->toBe('https://forums.test/new-message?username=orion.p&title=Regarding%20Parts%20Tracker%20file%20parts%2F3001.dat');
    Http::assertNothingSent();
});
