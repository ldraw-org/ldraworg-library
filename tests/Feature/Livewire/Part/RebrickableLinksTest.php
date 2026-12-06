<?php

use App\Enums\PartCategory;
use App\Enums\PartType;
use App\Enums\Permission;
use App\Livewire\Part\Show;
use App\Models\Part\Part;
use App\Models\RebrickablePart;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->mapped = RebrickablePart::create(['number' => '973pr0999', 'name' => 'Mapped', 'ldraw' => ['973p999'], 'bricklink' => ['973pb0999']]);
    $this->part = Part::factory()->official()->withRebrickablePart($this->mapped)->createQuietly([
        'filename' => 'parts/973p999.dat',
        'description' => 'Minifig Torso',
        'type' => PartType::Part,
        'category' => PartCategory::MinifigTorso,
    ]);
    $admin = User::factory()->create();
    $admin->givePermissionTo(Permission::RebrickablePartLink->value);
    $this->actingAs($admin);
});

it('adds a link by hand and makes it the preferred part for the keywords', function () {
    $chosen = RebrickablePart::create(['number' => '973pr9999', 'name' => 'Chosen', 'bricklink' => ['973pb9999']]);

    Livewire::test(Show::class, ['part' => $this->part])
        ->callAction('editRebrickableLinks', ['manual_ids' => [$chosen->id], 'preferred_id' => (string) $chosen->id])
        ->assertHasNoFormErrors();

    $part = $this->part->fresh();
    expect($part->rebrickable_parts->mapWithKeys(fn (RebrickablePart $rb) => [$rb->number => (bool) $rb->pivot->is_manual])->sortKeys()->all())
        ->toBe(['973pr0999' => false, '973pr9999' => true])
        ->and($part->rebrickable_part_id)->toBe($chosen->id)
        ->and($part->rebrickable_part_preferred_manual)->toBeTrue()
        ->and($part->has_minor_edit)->toBeTrue()
        ->and($part->keywords->pluck('keyword')->sort()->values()->all())->toBe(['Bricklink 973pb9999', 'Rebrickable 973pr9999']);
});

it('removes links added by hand and goes back to the automatic preferred part', function () {
    $chosen = RebrickablePart::create(['number' => '973pr9999', 'name' => 'Chosen']);
    $this->part->rebrickable_parts()->attach($chosen->id, ['is_manual' => true]);
    $this->part->update(['rebrickable_part_id' => $chosen->id, 'rebrickable_part_preferred_manual' => true]);

    Livewire::test(Show::class, ['part' => $this->part])
        ->callAction('editRebrickableLinks', ['manual_ids' => [], 'preferred_id' => 'auto'])
        ->assertHasNoFormErrors();

    expect($this->part->fresh())
        ->rebrickable_parts->pluck('number')->all()->toBe(['973pr0999'])
        ->rebrickable_part_id->toBe($this->mapped->id)
        ->rebrickable_part_preferred_manual->toBeFalse();
});

it('ignores Rebrickable parts the downloads map to another part', function () {
    $elsewhere = RebrickablePart::create(['number' => '973pr0001', 'name' => 'Elsewhere', 'ldraw' => ['973p01']]);

    Livewire::test(Show::class, ['part' => $this->part])
        ->callAction('editRebrickableLinks', ['manual_ids' => [$elsewhere->id], 'preferred_id' => 'auto']);

    expect($this->part->fresh()->rebrickable_parts->pluck('number')->all())->toBe(['973pr0999']);
});

it('hides the action without the permission', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(Show::class, ['part' => $this->part])
        ->assertActionHidden('editRebrickableLinks');
});
