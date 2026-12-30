<?php

use App\Enums\PartCategory;
use App\Enums\PartType;
use App\Enums\Permission;
use App\Livewire\TorsoShortcutHelper;
use App\Models\LdrawColour;
use App\Models\Part\Part;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $user = User::factory()->create(['ca_confirm' => true]);
    $user->givePermissionTo(Permission::PartSubmitRegular->value);
    $this->actingAs($user);
    $this->parts = torsoShortcutParts();
});

it('fills the name and description from the template and torso', function () {
    Livewire::test(TorsoShortcutHelper::class)
        ->assertSet('data.templateId', $this->parts['template']->id)
        ->set('data.torso', $this->parts['torso']->id)
        ->assertSet('data.name', '76382p01.dat')
        ->assertSet('data.description', 'Minifig Torso Assembly with Logo Pattern');
});

it('does not error when the torso is cleared', function () {
    Livewire::test(TorsoShortcutHelper::class)
        ->set('data.torso', $this->parts['torso']->id)
        ->set('data.torso', null)
        ->assertOk()
        ->assertSet('data.name', '76382p01.dat');
});

it('rebuilds the part fields, name and description and clears part choices when the template changes', function () {
    $partFactory = fn (array $attributes): Part => Part::factory()->official()->createQuietly($attributes + ['type' => PartType::Part]);
    $hand = $partFactory(['filename' => 'parts/3820.dat', 'description' => 'Minifig Hand', 'category' => PartCategory::MinifigHand]);
    $otherTemplate = Part::factory()->official()->withBody('1 16 -15 8 0 1 0 0 0 1 0 0 0 1 3820.dat')->createQuietly([
        'filename' => 'parts/16360.dat', 'description' => 'Minifig Torso Assembly Short Arms', 'category' => PartCategory::MinifigUpper, 'type' => PartType::Part,
    ]);
    $otherTemplate->subparts()->attach($hand->id);

    Livewire::test(TorsoShortcutHelper::class)
        ->assertSee('3818 - Minifig Arm Right')
        ->set('data.torso', $this->parts['torso']->id)
        ->set('data.parts.1.variation', '3818p01.dat')
        ->set('data.templateId', $otherTemplate->id)
        ->assertSee('3820 - Minifig Hand')
        ->assertDontSee('3818 - Minifig Arm Right')
        ->assertSet('data.name', '16360p01.dat')
        ->assertSet('data.description', 'Minifig Torso Assembly Short Arms with Logo Pattern')
        ->assertSet('data.parts', [0 => ['variation' => null, 'color' => 16]]);
});

it('defaults each part to the main colour', function () {
    Livewire::test(TorsoShortcutHelper::class)
        ->assertSet('data.parts', [1 => ['variation' => null, 'color' => 16]]);
});

it('generates the file and forces the viewer to re-render on reaching the review step', function () {
    LdrawColour::factory()->create(['code' => 16, 'name' => 'Main_Colour']);

    Livewire::test(TorsoShortcutHelper::class)
        ->set('data.torso', $this->parts['torso']->id)
        ->set('data.keywords', 'Set 6399')
        ->set('data.bricklink', '973p01c01')
        ->goToWizardStep(3)
        ->assertHasNoErrors()
        ->assertSet('data.new_part', fn (string $text): bool => str_contains($text, '973p01.dat'))
        ->assertDispatched('3d-viewer-render-model', fn (string $event, array $params): bool => $params['force'] === true);
});

it('requires a colour for each part', function () {
    Livewire::test(TorsoShortcutHelper::class)
        ->set('data.torso', $this->parts['torso']->id)
        ->set('data.keywords', 'Set 6399')
        ->set('data.bricklink', '973p01c01')
        ->set('data.parts.1.color', null)
        ->call('submitFile')
        ->assertHasErrors(['data.parts.1.color' => 'required']);
});

it('rejects a name without .dat that matches an existing part', function () {
    Part::factory()->unofficial()->createQuietly(['filename' => 'parts/76382p01.dat', 'type' => PartType::Part]);

    Livewire::test(TorsoShortcutHelper::class)
        ->set('data.torso', $this->parts['torso']->id)
        ->set('data.name', '76382p01')
        ->set('data.keywords', 'Set 6399')
        ->set('data.bricklink', '973p01c01')
        ->call('submitFile')
        ->assertHasErrors(['data.name']);
});

it('reports a missing name as a validation error', function () {
    Livewire::test(TorsoShortcutHelper::class)
        ->set('data.torso', $this->parts['torso']->id)
        ->set('data.name', '')
        ->set('data.keywords', 'Set 6399')
        ->set('data.bricklink', '973p01c01')
        ->call('submitFile')
        ->assertHasErrors(['data.name' => 'required']);
});
