<?php

use App\Enums\PartCategory;
use App\Enums\PartType;
use App\Enums\Permission;
use App\Jobs\UpdateZip;
use App\Livewire\Part\Show;
use App\Models\Part\Part;
use App\Models\Part\PartEvent;
use App\Models\User;
use Filament\Forms\Components\Select;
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

it('offers each folder once and starts on the current folder', function () {
    $part = Part::factory()->unofficial()->create(['filename' => 'parts/3001.dat', 'type' => PartType::Shortcut, 'category' => PartCategory::Brick]);

    Livewire::test(Show::class, ['part' => $part])
        ->mountAction('editNumber')
        ->assertActionDataSet(['newfolder' => 'parts'])
        ->assertFormFieldExists('newfolder', function (Select $field): bool {
            return array_keys($field->getOptions()) === ['parts', 'parts/s', 'p', 'p/8', 'p/48', 'parts/helpers'];
        });
});

it('keeps a shortcut a shortcut when it is renamed in the parts folder', function () {
    $part = Part::factory()->unofficial()->create(['filename' => 'parts/3001.dat', 'type' => PartType::Shortcut, 'category' => PartCategory::Brick]);

    Livewire::test(Show::class, ['part' => $part])
        ->callAction('editNumber', data: ['newname' => '3002'])
        ->assertHasNoActionErrors();

    expect($part->fresh())->filename->toBe('parts/3002.dat')->type->toBe(PartType::Shortcut);
});

it('makes a part moved into the parts folder a Part', function () {
    $part = Part::factory()->unofficial()->create(['filename' => 'parts/s/3001s01.dat', 'type' => PartType::Subpart, 'category' => null, 'description' => 'Brick 1 x 2 Side', 'header' => '0 Brick 1 x 2 Side']);

    Livewire::test(Show::class, ['part' => $part])
        ->callAction('editNumber', data: ['newfolder' => 'parts'])
        ->assertHasNoActionErrors();

    expect($part->fresh())->filename->toBe('parts/3001s01.dat')->type->toBe(PartType::Part);
});

it('shows a form error when a part moved into the parts folder has no category in its header', function () {
    $part = Part::factory()->unofficial()->create(['filename' => 'parts/s/3001s01.dat', 'type' => PartType::Subpart, 'category' => null, 'header' => '0 ~Not A Category Side']);

    Livewire::test(Show::class, ['part' => $part])
        ->callAction('editNumber', data: ['newfolder' => 'parts'])
        ->assertHasActionErrors(['newname']);

    expect($part->fresh())->filename->toBe('parts/s/3001s01.dat')->type->toBe(PartType::Subpart);
});

it('shows a form error when neither the folder nor the name is changed', function () {
    $part = Part::factory()->unofficial()->create(['filename' => 'parts/3001.dat', 'type' => PartType::Part, 'category' => PartCategory::Brick]);

    Livewire::test(Show::class, ['part' => $part])
        ->callAction('editNumber')
        ->assertHasActionErrors(['newname']);
});

it('hides the move button on official parts outside the parts folder', function () {
    $part = Part::factory()->official()->create(['filename' => 'parts/s/3001s01.dat', 'type' => PartType::Subpart, 'category' => null]);

    Livewire::test(Show::class, ['part' => $part])
        ->assertActionHidden('editNumber');
});

it('refuses new names that submit would refuse', function (string $newname) {
    $part = Part::factory()->unofficial()->create(['filename' => 'parts/3001.dat', 'type' => PartType::Part, 'category' => PartCategory::Brick]);

    Livewire::test(Show::class, ['part' => $part])
        ->callAction('editNumber', data: ['newname' => $newname])
        ->assertHasActionErrors(['newname']);

    expect($part->fresh()->filename)->toBe('parts/3001.dat');
})->with([
    'space' => ['30 02'],
    'other character' => ['3002+'],
    'folder separator' => ['s\\3001s01'],
]);

it('lowercases the new name', function () {
    $part = Part::factory()->unofficial()->create(['filename' => 'parts/3001.dat', 'type' => PartType::Part, 'category' => PartCategory::Brick]);

    Livewire::test(Show::class, ['part' => $part])
        ->callAction('editNumber', data: ['newname' => '3002A.DAT'])
        ->assertHasNoActionErrors();

    expect($part->fresh()->filename)->toBe('parts/3002a.dat');
});

it('shows a refused move as a form error', function () {
    $part = Part::factory()->official()->create(['filename' => 'parts/3001.dat', 'type' => PartType::Part, 'category' => PartCategory::Brick]);
    Part::factory()->official()->create(['filename' => 'parts/3002.dat', 'type' => PartType::Part, 'category' => PartCategory::Brick]);

    Livewire::test(Show::class, ['part' => $part])
        ->callAction('editNumber', data: ['newname' => '3002'])
        ->assertHasActionErrors(['newname']);

    expect(Part::unofficial()->count())->toBe(0);
});
