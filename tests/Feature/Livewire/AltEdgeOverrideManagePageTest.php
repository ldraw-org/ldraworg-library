<?php

use App\Enums\Permission;
use App\Livewire\Dashboard\Admin\Pages\AltEdgeOverrideManagePage;
use App\Models\AltEdgeOverride;
use App\Models\User;
use App\Services\LDConfig\LDCfgaltGenerator;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake();
    Storage::put('library/official/LDConfig.ldr', ldconfigText());
    $this->editor = User::factory()->create();
    $this->editor->givePermissionTo(Permission::LdconfigEdit->value);
    $this->actingAs($this->editor);
});

/**
 * LDCfgalt.ldr as it should be generated from the test LDConfig with the exceptions stored now.
 */
function expectedLdcfgalt(): string
{
    return app(LDCfgaltGenerator::class)->generate(ldconfigText(), AltEdgeOverride::pluck('edge', 'code')->all());
}

it('adds an exception approved by the editor for the colour as it is now and regenerates LDCfgalt', function () {
    Livewire::test(AltEdgeOverrideManagePage::class)
        ->callAction(TestAction::make('create')->table(), ['code' => 1, 'edge' => '#abcdef', 'reason' => 'Looks better'])
        ->assertHasNoFormErrors();

    $override = AltEdgeOverride::firstWhere('code', 1);
    expect($override->only(['edge', 'value', 'reason', 'user_id']))
        ->toBe(['edge' => '#ABCDEF', 'value' => '#1E5AA8', 'reason' => 'Looks better', 'user_id' => $this->editor->id]);
    expect(Storage::get('library/official/LDCfgalt.ldr'))->toContain('VALUE #1E5AA8 EDGE #ABCDEF');
});

it('refuses an exception that is not valid', function (array $data, string $field) {
    AltEdgeOverride::factory()->create(['code' => 0]);

    Livewire::test(AltEdgeOverrideManagePage::class)
        ->callAction(TestAction::make('create')->table(), [...['code' => 1, 'edge' => '#ABCDEF', 'reason' => 'Why'], ...$data])
        ->assertHasFormErrors([$field]);

    expect(AltEdgeOverride::where('code', 1)->exists())->toBeFalse();
})->with([
    'a code LDConfig does not have' => [['code' => 2], 'code'],
    'a code that already has one' => [['code' => 0], 'code'],
    'an edge that is not #RRGGBB' => [['edge' => '24'], 'edge'],
    'no reason' => [['reason' => ''], 'reason'],
]);

it('re-approves an edited exception for the colour as it is now and regenerates LDCfgalt', function () {
    $override = AltEdgeOverride::factory()->create(['code' => 1, 'edge' => '#000000', 'value' => '#111111']);

    Livewire::test(AltEdgeOverrideManagePage::class)
        ->callAction(TestAction::make('edit')->table($override), ['edge' => '#123456', 'reason' => 'Darker'])
        ->assertHasNoFormErrors();

    expect($override->refresh()->only(['edge', 'value', 'reason', 'user_id']))
        ->toBe(['edge' => '#123456', 'value' => '#1E5AA8', 'reason' => 'Darker', 'user_id' => $this->editor->id]);
    expect(Storage::get('library/official/LDCfgalt.ldr'))->toBe(expectedLdcfgalt());
});

it('goes back to the rule edge when an exception is deleted', function () {
    $override = AltEdgeOverride::factory()->create(['code' => 1, 'edge' => '#ABCDEF', 'value' => '#1E5AA8']);

    Livewire::test(AltEdgeOverrideManagePage::class)
        ->callAction(TestAction::make('delete')->table($override));

    expect(AltEdgeOverride::where('code', 1)->exists())->toBeFalse();
    expect(Storage::get('library/official/LDCfgalt.ldr'))->toContain('VALUE #1E5AA8 EDGE #16437D');
});

it('shows whether each exception still matches LDConfig', function () {
    $current = AltEdgeOverride::factory()->create(['code' => 0, 'value' => '#1B2A34']);
    $changed = AltEdgeOverride::factory()->create(['code' => 1, 'value' => '#000000']);
    $missing = AltEdgeOverride::factory()->create(['code' => 99]);

    Livewire::test(AltEdgeOverrideManagePage::class)
        ->assertTableColumnStateSet('status', 'Current', $current)
        ->assertTableColumnStateSet('status', 'Stale: VALUE now #1E5AA8, approved for #000000', $changed)
        ->assertTableColumnStateSet('status', 'Stale: colour not in LDConfig', $missing);
});
