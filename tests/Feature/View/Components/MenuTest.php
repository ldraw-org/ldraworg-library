<?php

use App\Enums\Permission;
use App\Models\Part\PartRelease;
use App\Models\User;
use App\View\Components\Menu;
use Illuminate\Http\Request;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

/**
 * @return list<string>
 */
function currentMenuLinks(TestResponse $response): array
{
    preg_match_all('/<a href="([^"]+)"\s+aria-current="page"/', $response->getContent(), $matches);

    return $matches[1];
}

/**
 * @return list<string>
 */
function currentSectionLinks(TestResponse $response): array
{
    preg_match_all('/<a href="([^"]+)"\s+aria-current="true"/', $response->getContent(), $matches);

    return $matches[1];
}

it('marks only the link matching the current page and query as current', function (string $uri, string $expected) {
    PartRelease::factory()->create(['enabled' => true]);

    $response = $this->get($uri);

    $response->assertOk();
    expect(currentMenuLinks($response))->toBe([url($expected)]);
})->with([
    'link with a query' => ['/updates?latest', '/updates?latest'],
    'link without a query' => ['/updates', '/updates'],
    'page with an unrelated query' => ['/updates?page=2', '/updates'],
]);

it('marks a menu item as current on a page under it', function () {
    $user = User::factory()->create()->givePermissionTo(Permission::DocumentManage);

    $response = $this->actingAs($user)->get(route('admin.documents.create'));

    $response->assertOk();
    expect(currentMenuLinks($response))->toBe([route('admin.documents.index')]);
});

it('leaves out groups with no item the user may see', function () {
    $user = User::factory()->create()->givePermissionTo(Permission::DocumentManage);

    $response = $this->actingAs($user)->get(route('admin.documents.index'));

    $response->assertOk()
        ->assertSee('Add/Edit Documentation')
        ->assertDontSee('Add/Edit Documentation Categories')
        ->assertDontSee('Library General');
});

it('renders groups as buttons that report whether they are open', function () {
    $response = $this->get(route('tracker.activity'));

    $response->assertOk()
        ->assertSee('<button type="button"', false)
        ->assertSee('aria-expanded="false"', false)
        ->assertDontSee('href="#"', false);
});

it('renders the account menu as a button with a logout form for a signed-in user', function () {
    $response = $this->actingAs(User::factory()->create())->get(route('tracker.activity'));

    $response->assertOk()
        ->assertSee('aria-label="Account menu"', false)
        ->assertSee('<form method="POST" action="' . route('logout') . '">', false);
});

it('highlights a group when one of its items is the current page', function () {
    $menu = new Menu('tracker', Request::create(route('tracker.history')));

    $other = collect($menu->items)->firstWhere('label', 'Other');
    expect($other['active'])->toBeTrue();
});

it('marks the section of the page as current in the section links', function (string $page, string $section) {
    $response = $this->get(route($page));

    $response->assertOk();
    expect(currentSectionLinks($response))->toBe([route($section)]);
})->with([
    'tracker page' => ['tracker.activity', 'tracker.main'],
    'library page' => ['pbg', 'index'],
    'omr page' => ['omr.sets.index', 'omr.main'],
    'documentation page' => ['documentation.index', 'documentation.index'],
]);

it('marks no section as current on admin pages', function () {
    $user = User::factory()->create()->givePermissionTo(Permission::DocumentManage);

    $response = $this->actingAs($user)->get(route('admin.documents.index'));

    $response->assertOk();
    expect(currentSectionLinks($response))->toBe([]);
});

it('leaves out the section menu when the section has no items', function () {
    $response = $this->get(route('documentation.index'));

    $response->assertOk()
        ->assertSee('aria-label="Sections"', false)
        ->assertDontSee('aria-label="Section menu"', false);
});
