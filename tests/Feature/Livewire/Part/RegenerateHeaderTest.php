<?php

use App\Enums\Permission;
use App\Jobs\UpdateZip;
use App\Livewire\Part\Show;
use App\Models\Part\Part;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('updates the unofficial zip when regenerating a part header changes it', function () {
    Queue::fake();
    $editor = User::factory()->create(['ca_confirm' => true]);
    $editor->givePermissionTo(Permission::PartEditHeader->value);
    $part = Part::factory()->unofficial()->inPartsFolder()->create();

    $page = Livewire::actingAs($editor)->test(Show::class, ['part' => $part]);
    $page->callAction('regenerateHeader');
    $page->callAction('regenerateHeader');

    expect($part->fresh()->header)->toContain($part->description);
    Queue::assertPushed(UpdateZip::class, 1);
});
