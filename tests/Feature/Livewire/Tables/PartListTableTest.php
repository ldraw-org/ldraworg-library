<?php

use App\Enums\PartStatus;
use App\Enums\VoteType;
use App\Livewire\Tables\PartListTable;
use App\Models\Part\Part;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * @return array<string, mixed>
 */
function partListRule(string $type, string $operator): array
{
    return ['tableFilters' => ['queryBuilder' => ['rules' => [
        'rule' => ['type' => $type, 'data' => ['operator' => $operator, 'settings' => []]],
    ]]]];
}

it('lists every part below a part that is ready for admin', function (PartStatus $status) {
    $parent = Part::factory()->create(['part_status' => $status]);
    $subpart = Part::factory()->create();
    $nested = Part::factory()->create();
    $parent->subparts()->attach($subpart);
    $subpart->subparts()->attach($nested);

    $otherParent = Part::factory()->create(['part_status' => PartStatus::Needs1MoreVote]);
    $otherSubpart = Part::factory()->create();
    $otherParent->subparts()->attach($otherSubpart);

    $this->actingAs(User::factory()->create());

    Livewire::withQueryParams(['tableFilters' => ['parent_ready_for_admin' => ['isActive' => true]]])
        ->test(PartListTable::class)
        ->assertCountTableRecords(2)
        ->assertCanSeeTableRecords([$subpart, $nested]);
})->with([PartStatus::Certified, PartStatus::AwaitingAdminReview]);

it('filters on whether an unofficial part is a fix', function () {
    $official = Part::factory()->official()->withFix()->create();
    $new = Part::factory()->unofficial()->create();

    Livewire::withQueryParams(partListRule('is_fix', 'is_fix'))
        ->test(PartListTable::class)
        ->assertCountTableRecords(1)
        ->assertCanSeeTableRecords([$official->unofficial_part]);

    Livewire::withQueryParams(partListRule('is_fix', 'is_fix.inverse'))
        ->test(PartListTable::class)
        ->assertCountTableRecords(1)
        ->assertCanSeeTableRecords([$new]);
});

it('does not carry the search or filters over to the next visit', function () {
    Livewire::withQueryParams([
        'tableSearch' => '3001',
        'tableFilters' => ['category' => ['values' => ['Brick']]],
    ])
        ->test(PartListTable::class)
        ->assertSet('tableSearch', '3001')
        ->set('tableSearch', '3002')
        ->set('tableFilters.category.values', ['Plate']);

    Livewire::withQueryParams([])
        ->test(PartListTable::class)
        ->assertSet('tableSearch', '')
        ->assertSet('tableFilters.category.values', []);
});

it('puts the search and filters in the url', function () {
    $effects = Livewire::test(PartListTable::class)->effects;

    expect($effects['url'])->toHaveKeys(['tableSearch', 'tableFilters']);
});

it('keeps the search from the url as typed', function (mixed $search, string $expected) {
    Livewire::withQueryParams(['tableSearch' => $search])
        ->test(PartListTable::class)
        ->assertOk()
        ->assertSet('tableSearch', $expected, strict: true);
})->with([
    'number' => ['3001', '3001'],
    'exponent' => ['1e5', '1e5'],
    'quoted phrase' => ['"Charles The Great"', '"Charles The Great"'],
    'array' => [['3001'], ''],
]);

it('does not run more queries for each official part with a fix', function () {
    $countQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(PartListTable::class)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $createFix = function (): void {
        $official = Part::factory()->official()->withFix()->create();
        Vote::factory()->create(['part_id' => $official->unofficial_part_id, 'vote_type' => VoteType::Certify]);
    };

    $createFix();
    $countQueries();
    $queriesForOne = $countQueries();

    $createFix();
    $createFix();

    expect($countQueries())->toBe($queriesForOne);
});
