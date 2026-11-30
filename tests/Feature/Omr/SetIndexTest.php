<?php

use App\Enums\License;
use App\Livewire\Omr\Set\Index;
use App\Models\Omr\OmrModel;
use App\Models\Omr\Set;
use App\Models\Omr\Theme;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Theme::create(['id' => 1, 'name' => 'Town']);
    Theme::create(['id' => 2, 'name' => 'City', 'parent_id' => 1]);
    Theme::create(['id' => 3, 'name' => 'Police', 'parent_id' => 2]);
});

function omrSetWithModel(string $number, int $themeId = 1, ?User $author = null): Set
{
    $set = Set::create(['number' => $number, 'name' => "Set {$number}", 'year' => 1990, 'rb_url' => '', 'theme_id' => $themeId]);
    OmrModel::create([
        'user_id' => ($author ?? User::factory()->create())->id,
        'set_id' => $set->id,
        'approved' => true,
        'missing_parts' => false,
        'missing_patterns' => false,
        'missing_stickers' => false,
        'alt_model' => false,
        'license' => License::CC_BY_2,
    ]);

    return $set;
}

function queriesRun(Closure $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $callback();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

it('shows the full theme path of each set', function () {
    omrSetWithModel('6398-1', 3);

    Livewire::test(Index::class)
        ->assertSee('Town > City > Police');
});

it('sorts set numbers numerically by default', function () {
    $sets = collect(['10001-1', '3942-10', '3942-2', '948-1'])
        ->mapWithKeys(fn (string $number) => [$number => omrSetWithModel($number)]);

    Livewire::test(Index::class)
        ->assertCanSeeTableRecords(
            [$sets['948-1'], $sets['3942-2'], $sets['3942-10'], $sets['10001-1']],
            inOrder: true,
        );
});

it('does not run more queries as the set list grows', function () {
    omrSetWithModel('948-1', 3);
    $oneSet = queriesRun(fn () => Livewire::test(Index::class));

    omrSetWithModel('3942-1', 2);
    omrSetWithModel('10001-1', 1);
    $threeSets = queriesRun(fn () => Livewire::test(Index::class));

    expect($threeSets)->toBe($oneSet);
});

it('does not run more queries as the latest models list grows', function () {
    omrSetWithModel('948-1');
    $oneModel = queriesRun(fn () => Blade::render('<x-omr-model.latest />'));

    omrSetWithModel('3942-1');
    omrSetWithModel('10001-1');
    $threeModels = queriesRun(fn () => Blade::render('<x-omr-model.latest />'));

    expect($threeModels)->toBe($oneModel);
});
