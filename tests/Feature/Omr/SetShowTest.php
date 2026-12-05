<?php

use App\Enums\License;
use App\Livewire\Omr\Set\Show;
use App\Models\Omr\OmrModel;
use App\Models\Omr\Set;
use App\Models\Omr\Theme;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Theme::create(['id' => 1, 'name' => 'Town']);
    $this->set = Set::create(['number' => '6399-1', 'name' => 'Airport Shuttle', 'year' => 1990, 'rb_url' => '', 'theme_id' => 1]);
    $model = [
        'user_id' => User::factory()->create()->id,
        'set_id' => $this->set->id,
        'approved' => true,
        'missing_parts' => false,
        'missing_patterns' => false,
        'missing_stickers' => false,
        'notes' => ['notes' => ''],
        'license' => License::CC_BY_2,
    ];
    $this->altModel = OmrModel::create([...$model, 'alt_model' => true, 'alt_model_name' => 'Plane B']);
    $this->mainModel = OmrModel::create([...$model, 'alt_model' => false]);
});

it('tiles every model of the set with the main model first', function () {
    Livewire::test(Show::class, ['set' => $this->set])
        ->assertSeeHtmlInOrder([
            "wire:click=\"openModal({$this->mainModel->id})\"",
            'Main Model',
            "wire:click=\"openModal({$this->altModel->id})\"",
            'Plane B',
        ]);
});

it('opens the clicked model in the 3D view', function () {
    Livewire::test(Show::class, ['set' => $this->set])
        ->call('openModal', $this->altModel->id)
        ->assertDispatched('open-modal', id: 'ldbi')
        ->assertDispatched('ldbi-render-model', modelId: $this->altModel->id, mainModelName: '6399-1_Plane-B.mpd');
});
