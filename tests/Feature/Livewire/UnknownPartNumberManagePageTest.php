<?php

use App\Enums\Permission;
use App\Livewire\Dashboard\Admin\Pages\UnknownPartNumberManagePage;
use App\Models\Part\Part;
use App\Models\Part\UnknownPartNumber;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $manager = User::factory()->create();
    $manager->givePermissionTo(Permission::UnknownPartNumberManage->value);
    $this->actingAs($manager);
});

function unknownNumberReservation(int $number, string $reservedAt, bool $inUse = false): UnknownPartNumber
{
    $unk = UnknownPartNumber::create(['number' => $number, 'user_id' => User::factory()->create()->id]);
    $unk->created_at = $reservedAt;
    $unk->save();
    if ($inUse) {
        Part::factory()->unofficial()->create(['filename' => "parts/u{$number}.dat", 'unknown_part_number_id' => $unk->id]);
    }

    return $unk;
}

it('filters to reservations unused for over a year', function () {
    $stale = unknownNumberReservation(9001, '2025-01-01');
    $recent = unknownNumberReservation(9002, now()->subMonth()->toDateTimeString());
    $oldInUse = unknownNumberReservation(9003, '2025-01-01', inUse: true);

    Livewire::test(UnknownPartNumberManagePage::class)
        ->filterTable('stale')
        ->assertCanSeeTableRecords([$stale])
        ->assertCanNotSeeTableRecords([$recent, $oldInUse]);
});

it('removes only the selected reservations no part uses', function () {
    $unused = unknownNumberReservation(9001, '2025-01-01');
    $inUse = unknownNumberReservation(9002, '2025-01-01', inUse: true);

    Livewire::test(UnknownPartNumberManagePage::class)
        ->selectTableRecords([$unused->id, $inUse->id])
        ->callAction(TestAction::make('remove')->table()->bulk());

    expect(UnknownPartNumber::pluck('number')->all())->toBe([9002]);
});

it('does not offer to remove a reservation in use', function () {
    $inUse = unknownNumberReservation(9001, '2025-01-01', inUse: true);

    Livewire::test(UnknownPartNumberManagePage::class)
        ->assertActionHidden(TestAction::make('delete')->table($inUse));
});
