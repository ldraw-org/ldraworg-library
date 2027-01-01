<?php

use App\Enums\PartCategory;
use App\Enums\PartType;
use App\Livewire\PbgGenerator;
use App\Models\Omr\Set;
use App\Models\Omr\Theme;
use App\Models\Part\Part;
use App\Models\RebrickablePart;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $set = Set::create([
        'number' => '1234-1',
        'name' => 'Test Set',
        'year' => 2026,
        'rb_url' => 'https://rebrickable.com/sets/1234-1/',
        'theme_id' => Theme::create(['name' => 'Test Theme'])->id,
        'refreshed_at' => now(),
    ]);
    $brick = RebrickablePart::create(['number' => '3001', 'name' => 'Brick']);
    Part::factory()->withRebrickablePart($brick)->create([
        'filename' => 'parts/3001.dat',
        'type' => PartType::Part,
        'category' => PartCategory::Brick,
    ]);
    $set->rebrickable_parts()->attach($brick->id, ['ldraw_colour_code' => 4, 'quantity' => 3, 'is_spare' => false]);
    $set->rebrickable_parts()->attach($brick->id, ['ldraw_colour_code' => 4, 'quantity' => 1, 'is_spare' => true]);
});

it('includes extra parts by default', function () {
    Livewire::test(PbgGenerator::class)
        ->set('data.set-number', '1234')
        ->call('makePbg')
        ->assertHasNoErrors()
        ->assertSee('3001.dat: [color=4][count=4]');
});

it('leaves out extra parts when the toggle is off', function () {
    Livewire::test(PbgGenerator::class)
        ->set('data.set-number', '1234')
        ->set('data.include-extra-parts', false)
        ->call('makePbg')
        ->assertHasNoErrors()
        ->assertSee('3001.dat: [color=4][count=3]');
});

it('accepts a set number typed with a leading # or spaces', function (string $setNumber) {
    Livewire::test(PbgGenerator::class)
        ->set('data.set-number', $setNumber)
        ->call('makePbg')
        ->assertHasNoErrors()
        ->assertSet('hasErrors', false)
        ->assertSee('3001.dat: [color=4]');
})->with(['#1234', '#1234-1', ' # 1234 ']);

it('only calls the Rebrickable API for a set missing from the downloads when logged in', function (bool $loggedIn, int $apiCalls, string $error) {
    Cache::flush();
    fakeRebrickableCsv(['sets' => ['set_num,name,year,theme_id,num_parts,img_url']]);
    Http::fake(['rebrickable.com/*' => Http::response(['detail' => 'Not found.'], 404)]);
    if ($loggedIn) {
        $this->actingAs(User::factory()->create());
    }

    Livewire::test(PbgGenerator::class)
        ->set('data.set-number', '9999')
        ->call('makePbg')
        ->assertSet('errors', [$error]);

    Http::assertSentCount($apiCalls);
})->with([
    'guest' => [false, 0, 'Set Not Found. Log in to look it up at Rebrickable.'],
    'logged in' => [true, 1, 'Set Not Found'],
]);

it('only calls the Rebrickable API for the parts of a never synced set when logged in', function (bool $loggedIn, int $apiCalls) {
    Cache::flush();
    fakeRebrickableCsv([
        'inventories' => ['id,version,set_num'],
        'inventory_minifigs' => ['inventory_id,fig_num,quantity'],
        'inventory_sets' => ['inventory_id,set_num,quantity'],
        'inventory_parts' => ['inventory_id,part_num,color_id,quantity,is_spare,img_url'],
    ]);
    Set::where('number', '1234-1')->update(['refreshed_at' => null]);
    Http::fake(['rebrickable.com/*' => Http::response(null, 404)]);
    if ($loggedIn) {
        $this->actingAs(User::factory()->create());
    }

    Livewire::test(PbgGenerator::class)
        ->set('data.set-number', '1234')
        ->call('makePbg')
        ->assertSet('errors', ['Unable to load the set parts from Rebrickable']);

    Http::assertSentCount($apiCalls);
})->with([
    'guest' => [false, 0],
    'logged in' => [true, 1],
]);
