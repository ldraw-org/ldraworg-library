<?php

use App\Enums\PartCategory;
use App\Enums\PartType;
use App\Enums\Permission;
use App\Jobs\UpdateZip;
use App\Livewire\Part\Show;
use App\Models\Part\Part;
use App\Models\Part\PartEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    $user = User::factory()->create(['ca_confirm' => true]);
    $user->givePermissionTo(Permission::PartEditNumber->value);
    $this->actingAs($user);
});

it('adds both the moved part and its moved-to stub to the unofficial zip when an official part is moved', function () {
    $part = Part::factory()->official()->create(['filename' => 'parts/3001.dat', 'type' => PartType::Part, 'category' => PartCategory::Brick]);

    Livewire::test(Show::class, ['part' => $part])
        ->callAction('editNumber', data: ['newname' => '3002'])
        ->assertHasNoActionErrors();

    $moved = Part::unofficial()->firstWhere('filename', 'parts/3002.dat');
    $stub = Part::unofficial()->firstWhere('filename', 'parts/3001.dat');

    Queue::assertPushed(UpdateZip::class, fn (UpdateZip $job) => invade($job)->part->is($moved));
    Queue::assertPushed(UpdateZip::class, fn (UpdateZip $job) => invade($job)->part->is($stub));
});

it('submits and zips only the moved to part when an official part is moved onto an existing unofficial part', function () {
    $part = Part::factory()->official()->create(['filename' => 'parts/3001.dat', 'type' => PartType::Part, 'category' => PartCategory::Brick]);
    $existing = Part::factory()->unofficial()->create(['filename' => 'parts/3002.dat', 'type' => PartType::Part, 'category' => PartCategory::Brick]);

    Livewire::test(Show::class, ['part' => $part])
        ->callAction('editNumber', data: ['newname' => '3002'])
        ->assertHasNoActionErrors();

    $stub = Part::unofficial()->firstWhere('filename', 'parts/3001.dat');

    Queue::assertPushed(UpdateZip::class, 1);
    Queue::assertPushed(UpdateZip::class, fn (UpdateZip $job) => invade($job)->part->is($stub));
    expect(PartEvent::where('part_id', $existing->id)->exists())->toBeFalse()
        ->and(PartEvent::where('part_id', $stub->id)->exists())->toBeTrue();
});

it('hides the move button on an unofficial fix of an official part', function () {
    $official = Part::factory()->official()->withFix()->create(['filename' => 'parts/3001.dat', 'type' => PartType::Part, 'category' => PartCategory::Brick]);

    Livewire::test(Show::class, ['part' => $official->unofficial_part])
        ->assertActionHidden('editNumber');
});

it('shows a refused move as a form error', function () {
    $part = Part::factory()->official()->create(['filename' => 'parts/3001.dat', 'type' => PartType::Part, 'category' => PartCategory::Brick]);
    Part::factory()->official()->create(['filename' => 'parts/3002.dat', 'type' => PartType::Part, 'category' => PartCategory::Brick]);

    Livewire::test(Show::class, ['part' => $part])
        ->callAction('editNumber', data: ['newname' => '3002'])
        ->assertHasActionErrors(['newname']);

    expect(Part::unofficial()->count())->toBe(0);
});
