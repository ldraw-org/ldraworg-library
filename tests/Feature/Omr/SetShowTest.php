<?php

use App\Enums\License;
use App\Livewire\Omr\Set\Show;
use App\Models\Omr\OmrModel;
use App\Models\Omr\Set;
use App\Models\Omr\Theme;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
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
        ->assertDispatched('open-modal', id: '3d-viewer')
        ->assertDispatched('3d-viewer-render-model', modelId: $this->altModel->id, mainModelName: '6399-1_Plane-B.mpd');
});

it('downloads the model under its OMR filename', function () {
    Storage::fake(config('media-library.disk_name'));
    $this->altModel->addMediaFromString('0 Plane B')->usingFilename($this->altModel->filename())->toMediaCollection('file');

    Livewire::test(Show::class, ['set' => $this->set])
        ->callAction(TestAction::make('downloadModel')->arguments(['model' => $this->altModel->id]))
        ->assertFileDownloaded('6399 - Airport Shuttle - Plane B.mpd', '0 Plane B');
});

it('ignores download and view requests for a model of another set', function () {
    $otherSet = Set::create(['number' => '6400-1', 'name' => 'Other Set', 'year' => 1990, 'rb_url' => '', 'theme_id' => 1]);
    $otherModel = $this->mainModel->replicate()->fill(['set_id' => $otherSet->id]);
    $otherModel->save();

    Livewire::test(Show::class, ['set' => $this->set])
        ->call('mountAction', 'downloadModel', ['model' => $otherModel->id])
        ->assertNoFileDownloaded()
        ->call('mountAction', 'viewModel', ['model' => $otherModel->id])
        ->assertNotDispatched('3d-viewer-render-model');
});
