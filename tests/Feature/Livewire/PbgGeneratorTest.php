<?php

use App\Enums\PartCategory;
use App\Enums\PartType;
use App\Livewire\PbgGenerator;
use App\Models\Omr\Set;
use App\Models\Omr\Theme;
use App\Models\Part\Part;
use App\Models\RebrickablePart;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
