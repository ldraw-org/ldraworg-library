<?php

use App\Enums\Permission;
use App\Livewire\Tables\UserUnknownNumbersTable;
use App\Models\Part\Part;
use App\Models\Part\UnknownPartNumber;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * @param iterable<int> $numbers
 */
function reserveForSomeoneElse(iterable $numbers): void
{
    $userId = User::factory()->create()->id;
    foreach (collect($numbers)->chunk(1000) as $chunk) {
        DB::table('unknown_part_numbers')->insert(
            $chunk->map(fn (int $number): array => ['number' => $number, 'user_id' => $userId])->all()
        );
    }
}

it('reserves the lowest free numbers from 9000 for the user and lists them', function () {
    $user = User::factory()->create()->givePermissionTo(Permission::PartSubmitRegular);
    reserveForSomeoneElse([9000, 9002]);
    $this->actingAs($user);

    Livewire::test(UserUnknownNumbersTable::class)
        ->callAction(TestAction::make('request')->table(), ['request_number' => 2])
        ->assertHasNoFormErrors()
        ->assertNotified('Reserved for you');

    expect($user->unknown_part_numbers()->orderBy('number')->pluck('number')->all())->toBe([9001, 9003]);
});

it('continues from 0001 once 9000 to 9999 are reserved', function () {
    $user = User::factory()->create()->givePermissionTo(Permission::PartSubmitRegular);
    reserveForSomeoneElse([...range(9000, 9999), 1]);
    $this->actingAs($user);

    Livewire::test(UserUnknownNumbersTable::class)
        ->callAction(TestAction::make('request')->table(), ['request_number' => 2]);

    expect($user->unknown_part_numbers()->orderBy('number')->pluck('number')->all())->toBe([2, 3]);
});

it('tells the user when fewer numbers are left than requested', function (array $free, string $title) {
    $user = User::factory()->create()->givePermissionTo(Permission::PartSubmitRegular);
    reserveForSomeoneElse(array_diff(range(1, 9999), $free));
    $this->actingAs($user);

    Livewire::test(UserUnknownNumbersTable::class)
        ->callAction(TestAction::make('request')->table(), ['request_number' => 2])
        ->assertNotified($title);

    expect($user->unknown_part_numbers()->pluck('number')->all())->toBe($free);
})->with([
    'one left' => [[4567], 'Only 1 of 2 numbers were left and are now reserved'],
    'none left' => [[], 'No uXXXX numbers are left to reserve'],
]);

it('shows numbers with four digits and links every part using them', function () {
    $user = User::factory()->create();
    $unused = UnknownPartNumber::create(['number' => 245, 'user_id' => $user->id]);
    $inUse = UnknownPartNumber::create(['number' => 9023, 'user_id' => $user->id]);
    $parts = collect(['parts/u9023.dat', 'parts/u9023p01.dat'])->map(fn (string $filename): Part => Part::factory()
        ->unofficial()
        ->create(['filename' => $filename, 'unknown_part_number_id' => $inUse->id]));
    $this->actingAs($user);

    Livewire::test(UserUnknownNumbersTable::class)
        ->assertSee('u0245')
        ->assertSee('Unused')
        ->assertSeeHtml(route('parts.show', $parts[0]))
        ->assertSeeHtml(route('parts.show', $parts[1]));
});

it('lets the user clear a note', function () {
    $user = User::factory()->create();
    $unk = UnknownPartNumber::create(['number' => 9001, 'user_id' => $user->id, 'notes' => 'Some part']);
    $this->actingAs($user);

    Livewire::test(UserUnknownNumbersTable::class)
        ->call('updateTableColumnState', 'notes', (string) $unk->id, '');

    expect($unk->fresh()->notes)->toBeEmpty();
});

it('only offers new numbers to users who may submit parts', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(UserUnknownNumbersTable::class)->assertActionHidden(TestAction::make('request')->table());
});
