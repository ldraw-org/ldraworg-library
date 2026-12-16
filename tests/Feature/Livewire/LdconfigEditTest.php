<?php

use App\Enums\Permission;
use App\Jobs\GenerateColourImages;
use App\Livewire\Dashboard\Admin\Pages\LdconfigEdit;
use App\Models\Avatar;
use App\Models\LdrawColour;
use App\Models\User;
use App\Services\LDConfig\LDCfgaltGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake();
    Queue::fake();
    Http::preventStrayRequests();
    $editor = User::factory()->create();
    $editor->givePermissionTo(Permission::LdconfigEdit->value);
    $this->actingAs($editor);
});

it('refuses a user without the LDConfig permission', function () {
    Storage::put('library/official/LDConfig.ldr', ldconfigText());
    $this->actingAs(User::factory()->create());

    Livewire::test(LdconfigEdit::class)->assertForbidden();
});

it('renders in the admin layout with the admin menu', function () {
    Storage::put('library/official/LDConfig.ldr', ldconfigText());

    $response = $this->get(route('admin.ldconfig.index'));

    $response->assertOk()->assertSee('Library General');
});

it('stays on the editor and lists whole-file errors', function () {
    Storage::put('library/official/LDConfig.ldr', ldconfigText());

    Livewire::test(LdconfigEdit::class)
        ->fillForm(['ldconfig-text' => ldconfigText(extra: ['0 !COLOUR Red CODE 1 VALUE #B40000 EDGE 5'])])
        ->call('review')
        ->assertHasFormErrors(['ldconfig-text' => [
            'CODE 1 is used more than once, on lines 8, 12',
            'EDGE 5 of Red on line 12 is not a defined colour code',
        ]])
        ->assertSet('reviewing', false);
});

it('shows the changes for review without saving them', function () {
    Storage::put('library/official/LDConfig.ldr', ldconfigText());

    Livewire::test(LdconfigEdit::class)
        ->fillForm(['ldconfig-text' => ldconfigText(extra: ['0 !COLOUR Red CODE 4 VALUE #B40000 EDGE #333333'])])
        ->call('review')
        ->assertHasNoFormErrors()
        ->assertSet('reviewing', true)
        ->assertSee('Added colour Red (CODE 4)')
        ->assertSee('LDConfig.ldr was changed but its !LDRAW_ORG Configuration UPDATE date is still 2026-05-29');

    expect(Storage::get('library/official/LDConfig.ldr'))->toBe(ldconfigText());
});

it('does not save past warnings that were not acknowledged', function () {
    Storage::put('library/official/LDConfig.ldr', ldconfigText());

    Livewire::test(LdconfigEdit::class)
        ->fillForm(['ldconfig-text' => ldconfigText(extra: ['0 // A comment'])])
        ->call('review')
        ->call('updateFiles')
        ->assertHasErrors(['acknowledgeWarnings']);

    expect(Storage::get('library/official/LDConfig.ldr'))->toBe(ldconfigText());
    expect(Storage::allFiles('backup/files'))->toBe([]);
    Queue::assertNotPushed(GenerateColourImages::class);
});

it('saves the file, backs up the old one, imports its colours and avatars and regenerates LDCfgalt', function () {
    Storage::put('library/official/LDConfig.ldr', ldconfigText());
    $new = ldconfigText(update: '2026-12-13', extra: ['0 // A comment']);

    Livewire::test(LdconfigEdit::class)
        ->fillForm(['ldconfig-text' => $new])
        ->call('review')
        ->call('updateFiles')
        ->assertHasNoErrors()
        ->assertSet('reviewing', false);

    expect(Storage::get('library/official/LDConfig.ldr'))->toBe($new);
    expect(Storage::get('library/official/LDCfgalt.ldr'))->toBe(app(LDCfgaltGenerator::class)->generate($new));
    $backups = Storage::allFiles('backup/files');
    expect($backups)->toHaveCount(1);
    expect($backups[0])->toEndWith('-LDConfig.ldr');
    expect(Storage::get($backups[0]))->toBe(ldconfigText());
    expect(LdrawColour::orderBy('code')->pluck('name', 'code')->all())
        ->toBe([0 => 'Black', 1 => 'Blue', 16 => 'Main_Colour', 24 => 'Edge_Colour']);
    expect(Avatar::pluck('part', 'category')->all())->toBe(['Brick' => '3001.dat']);
    Queue::assertPushed(GenerateColourImages::class);
});
