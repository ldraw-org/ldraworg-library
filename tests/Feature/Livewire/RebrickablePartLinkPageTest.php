<?php

use App\Enums\PartCategory;
use App\Enums\PartType;
use App\Enums\Permission;
use App\Livewire\Dashboard\Admin\Pages\RebrickablePartLinkPage;
use App\Models\Part\Part;
use App\Models\RebrickablePart;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $admin = User::factory()->create();
    $admin->givePermissionTo(Permission::RebrickablePartLink->value);
    $this->actingAs($admin);
});

function handLinkablePart(string $number, ?RebrickablePart $linked = null, bool $manual = false, PartCategory $category = PartCategory::Minifig): Part
{
    return Part::factory()->official()->createQuietly([
        'filename' => "parts/{$number}.dat",
        'description' => "Part {$number}",
        'type' => PartType::Part,
        'category' => $category,
        'rebrickable_part_id' => $linked?->id,
        'rebrickable_part_manual' => $manual,
    ]);
}

it('lists unlinked, placeholder-linked and hand-linked parts but not parts the downloads linked', function () {
    $rbPart = RebrickablePart::create(['number' => '3001', 'name' => 'Brick']);
    $local = RebrickablePart::create(['number' => 'u-004402', 'name' => 'Local', 'rb_part_category_id' => 58, 'is_local' => true]);
    $unlinked = handLinkablePart('970c00');
    $placeholder = handLinkablePart('004402a', $local, category: PartCategory::Sticker);
    $manual = handLinkablePart('973p999', $rbPart, manual: true);
    $linked = handLinkablePart('3001', $rbPart);
    $moved = Part::factory()->official()->createQuietly([
        'filename' => 'parts/3002.dat',
        'description' => '~Moved to 3001',
        'type' => PartType::Part,
        'category' => PartCategory::Moved,
    ]);

    Livewire::test(RebrickablePartLinkPage::class)
        ->assertCanSeeTableRecords([$unlinked, $placeholder, $manual])
        ->assertCanNotSeeTableRecords([$linked, $moved]);
});

it('links a part by hand, updating its keywords and marking an official part a minor edit', function () {
    $rbPart = RebrickablePart::create(['number' => '973pr9999', 'name' => 'Torso', 'bricklink' => ['973pb999']]);
    $part = handLinkablePart('973p999');

    Livewire::test(RebrickablePartLinkPage::class)
        ->callAction(TestAction::make('linkRebrickablePart')->table($part), ['rebrickable_part_id' => $rbPart->id])
        ->assertHasNoFormErrors()
        ->assertNotified('Rebrickable part linked');

    $part->refresh();
    expect($part->rebrickable_part_id)->toBe($rbPart->id)
        ->and($part->rebrickable_part_manual)->toBeTrue()
        ->and($part->has_minor_edit)->toBeTrue()
        ->and($part->keywords->pluck('keyword')->sort()->values()->all())->toBe(['Bricklink 973pb999', 'Rebrickable 973pr9999'])
        ->and($part->header)->toContain('Rebrickable 973pr9999');
});

it('refuses to link a part to a local placeholder sheet', function () {
    $local = RebrickablePart::create(['number' => 'u-004402', 'name' => 'Local', 'rb_part_category_id' => 58, 'is_local' => true]);
    $part = handLinkablePart('970c00');

    Livewire::test(RebrickablePartLinkPage::class)
        ->callAction(TestAction::make('linkRebrickablePart')->table($part), ['rebrickable_part_id' => $local->id])
        ->assertHasFormErrors(['rebrickable_part_id']);

    expect($part->fresh()->rebrickable_part_id)->toBeNull();
});

it('is forbidden without the permission', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(RebrickablePartLinkPage::class)->assertForbidden();
});
