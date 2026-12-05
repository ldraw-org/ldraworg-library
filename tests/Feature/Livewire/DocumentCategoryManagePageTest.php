<?php

use App\Enums\Permission;
use App\Livewire\Dashboard\Admin\Pages\DocumentCategoryManagePage;
use App\Models\Document\Document;
use App\Models\Document\DocumentCategory;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $manager = User::factory()->create();
    $manager->givePermissionTo(Permission::DocumentCategoryManage->value);
    $this->actingAs($manager);
});

it('creates a category with a slug from its title', function () {
    Livewire::test(DocumentCategoryManagePage::class)
        ->callAction(TestAction::make('create')->table(), ['title' => 'Some Specs'])
        ->assertHasNoFormErrors();

    expect(DocumentCategory::firstWhere('title', 'Some Specs')->slug)->toBe('some-specs');
});

it('rejects a new category whose title or slug is already taken', function (string $title) {
    DocumentCategory::factory()->create(['title' => 'Some Specs', 'slug' => 'some-specs']);

    Livewire::test(DocumentCategoryManagePage::class)
        ->callAction(TestAction::make('create')->table(), ['title' => $title])
        ->assertHasFormErrors(['title']);

    expect(DocumentCategory::count())->toBe(1);
})->with(['same title' => 'Some Specs', 'same slug' => 'Some Specs!']);

it('keeps the slug when a category is renamed', function () {
    $category = DocumentCategory::factory()->create(['title' => 'Old', 'slug' => 'old']);

    Livewire::test(DocumentCategoryManagePage::class)
        ->callAction(TestAction::make('edit')->table($category), ['title' => 'New'])
        ->assertHasNoFormErrors();

    expect($category->refresh())->title->toBe('New')->slug->toBe('old');
});

it('only offers delete for empty categories without a query per row', function () {
    $empty = DocumentCategory::factory()->create();
    $used = Document::factory()->create()->category;

    $countTableQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(DocumentCategoryManagePage::class)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $countTableQueries();
    $fewCategories = $countTableQueries();
    Document::factory()->count(5)->create();

    expect($countTableQueries())->toBe($fewCategories);

    Livewire::test(DocumentCategoryManagePage::class)
        ->assertActionVisible(TestAction::make('delete')->table($empty))
        ->assertActionHidden(TestAction::make('delete')->table($used));
});
