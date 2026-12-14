<?php

use App\Enums\Permission;
use App\Models\Document\Document;
use App\Models\Document\DocumentCategory;
use App\Models\Part\Part;
use App\Models\Part\PartRelease;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    User::factory()->create([
        'name' => 'TestUser',
        'realname' => 'Test User',
        'ca_confirm' => true,
    ]);
    Document::factory()->create();
});

describe('non bound routes', function () {
    test('public route should return ok', function (string $routename) {
        PartRelease::factory()->create(['enabled' => true]);

        $response = $this->get(route($routename));

        $response->assertOk();
    })
    ->with([
        'index',
        'model-viewer',
        'pbg',
        'icon-demo',
        'part-update.index',
        'parts.list',
        'parts.sticker-sheet.index',
        'parts.search.suffix',
        'tracker.main',
        'tracker.weekly',
        'tracker.history',
        'tracker.activity',
        'tracker.next-release',
        'omr.main',
        'omr.sets.index',
        'documentation.index',
        'categories-txt',
        'library-csv',
        'omr-csv',
        'part.weekly-api',
        'users.index'
    ]);

    test('auth routes', function (string $routename, array $permissions) {
        Storage::fake();
        Storage::put('library/official/LDConfig.ldr', '0 LDraw.org Configuration File');
        Storage::put('library/official/LDCfgalt.ldr', '0 LDraw.org Configuration File');
        Part::factory()->official()->withBody()->create(['filename' => 'parts/76382.dat', 'description' => 'Minifig Torso Template']);

        $response = $this->get(route($routename));
        $response->assertRedirect('/login');
        $user = User::firstWhere('name', 'TestUser');
        if ($permissions) {
            $user->syncPermissions([]);
            $user->save();
            $response = $this->actingAs($user)->get(route($routename));
            $response->assertForbidden();
        }
        $user->syncPermissions($permissions);
        $user->save();
        $response = $this->actingAs($user)->get(route($routename));
        $response->assertOk();
    })
    ->with([
        ['tracker.submit', [Permission::PartSubmitRegular]],
        ['tracker.torso-helper', [Permission::PartSubmitRegular]],
        ['tracker.release.create', [Permission::PartReleaseCreate]],
        ['dashboard.index', []],
        ['admin.index', [Permission::AdminDashboardView]],
        ['admin.users.index', [Permission::UserAdd]],
        ['admin.summaries.index', [Permission::ReviewSummaryManage]],
        ['admin.roles.index', [Permission::RoleManage]],
        ['admin.documents.index', [Permission::DocumentManage]],
        ['admin.documents.create', [Permission::DocumentManage]],
        ['admin.document-categories.index', [Permission::DocumentCategoryManage]],
        ['admin.part-keywords.index', [Permission::PartKeywordsManage]],
        ['admin.unknown-part-numbers.index', [Permission::UnknownPartNumberManage]],
        ['admin.settings.index', [Permission::SiteSettingsEdit]],
        ['admin.ldconfig.index', [Permission::LdconfigEdit]],
        ['admin.alt-edge-overrides.index', [Permission::LdconfigEdit]],
        ['omr.add', [Permission::OmrModelApprove]],
    ]);
});

describe('part bound routes', function () {
    test('part routes', function () {
        $part = Part::factory()->hasBody(1)->create();
        $release = PartRelease::factory()->create();

        $response = $this->get("/parts/{$part->id}");
        $response->assertOk();

        $response = $this->get("/parts/unofficial/{$part->filename}");
        $response->assertOk();

        $part->release()->associate($release);
        $part->save();

        $response = $this->get("/parts/{$part->filename}");
        $response->assertOk();
    });
});

describe('document routes', function () {

    test('document edit page', function () {
        $user = User::firstWhere('name', 'TestUser');
        $document = Document::query()->first();

        $user->syncPermissions([]);
        $this->actingAs($user)->get(route('admin.documents.edit', $document))->assertForbidden();

        $user->syncPermissions(Permission::DocumentManage);
        $this->actingAs($user)->get(route('admin.documents.edit', $document))->assertOk();
    });

    test('published, unrestricted document', function () {
        $user = User::firstWhere('name', 'TestUser');
        $document = Document::query()->first();
        $document->published = true;
        $document->save();

        $response = $this->actingAs($user)->get(route('documentation.show', [$document->category, $document]));
        $response->assertOk();
    });

    test('published, restricted document', function () {
        $document = Document::query()->first();
        $document->restricted = true;
        $document->published = true;
        $document->save();

        $user = User::firstWhere('name', 'TestUser');

        $user->syncPermissions([]);
        $user->save();
        $response = $this->actingAs($user)->get(route('documentation.show', [$document->category, $document]));
        $response->assertForbidden();

        $user->syncPermissions(Permission::DocumentViewRestricted);
        $user->save();
        $response = $this->actingAs($user)->get(route('documentation.show', [$document->category, $document]));
        $response->assertOk();
    });

    test('unpublished document', function () {
        $document = Document::query()->first();
        $document->published = false;
        $document->save();

        $user = User::firstWhere('name', 'TestUser');

        $user->syncPermissions([]);
        $user->save();
        $response = $this->actingAs($user)->get(route('documentation.show', [$document->category, $document]));
        $response->assertForbidden();

        $user->syncPermissions(Permission::DocumentViewUnpublished);
        $user->save();
        $response = $this->actingAs($user)->get(route('documentation.show', [$document->category, $document]));
        $response->assertOk();
    });

    test('document must belong to the category in the URL', function () {
        $document = Document::factory()->create(['published' => true, 'slug' => 'shared', 'content' => 'First body']);
        $other = Document::factory()->create(['published' => true, 'slug' => 'shared', 'content' => 'Second body']);

        $this->get(route('documentation.show', [$other->category, $document]))->assertOk()->assertSee('Second body')->assertDontSee('First body');
        $this->get(route('documentation.show', [DocumentCategory::factory()->create(), $document]))->assertNotFound();
    });

    test('index query count does not grow with the number of categories', function () {
        $countIndexQueries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('documentation.index'))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        Document::factory()->count(2)->create(['published' => true]);
        $fewCategories = $countIndexQueries();

        Document::factory()->count(5)->create(['published' => true]);

        expect($countIndexQueries())->toBe($fewCategories);
    });

    test('index hides restricted document titles from users who cannot view them', function () {
        $category = DocumentCategory::factory()->create();
        Document::factory()->for($category, 'category')->create(['published' => true, 'title' => 'Open Document']);
        Document::factory()->for($category, 'category')->create(['published' => true, 'restricted' => true, 'title' => 'Secret Document']);

        $this->get(route('documentation.index'))->assertOk()->assertSee('Open Document')->assertDontSee('Secret Document');

        $user = User::firstWhere('name', 'TestUser');
        $user->syncPermissions(Permission::DocumentViewRestricted);
        $this->actingAs($user)->get(route('documentation.index'))->assertOk()->assertSee('Secret Document');
    });

    test('index omits draft headings when every draft is hidden from the user', function () {
        $category = DocumentCategory::factory()->create();
        Document::factory()->for($category, 'category')->create(['published' => true, 'title' => 'Open Document']);
        Document::factory()->for($category, 'category')->create(['published' => true, 'restricted' => true, 'draft' => true, 'title' => 'Secret Draft']);

        $this->get(route('documentation.index'))->assertOk()->assertSee('Open Document')->assertDontSeeHtml('>Drafts</h2>')->assertDontSeeHtml('>Active</h2>');

        $user = User::firstWhere('name', 'TestUser');
        $user->syncPermissions(Permission::DocumentViewRestricted);
        $this->actingAs($user)->get(route('documentation.index'))->assertOk()->assertSeeInOrder(['Active', 'Open Document', 'Drafts', 'Secret Draft']);
    });

    test('unpublished restricted document needs both view permissions', function (array $permissions, bool $allowed) {
        $document = Document::query()->first();
        $document->update(['published' => false, 'restricted' => true]);
        $user = User::firstWhere('name', 'TestUser');
        $user->syncPermissions($permissions);

        $this->actingAs($user)
            ->get(route('documentation.show', [$document->category, $document]))
            ->assertStatus($allowed ? 200 : 403);
    })->with([
        'unpublished only' => [[Permission::DocumentViewUnpublished], false],
        'restricted only' => [[Permission::DocumentViewRestricted], false],
        'both' => [[Permission::DocumentViewUnpublished, Permission::DocumentViewRestricted], true],
    ]);

});
