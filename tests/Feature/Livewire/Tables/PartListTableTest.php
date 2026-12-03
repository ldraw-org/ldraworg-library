<?php

use App\Enums\PartStatus;
use App\Enums\VoteType;
use App\Livewire\Tables\PartListTable;
use App\Models\Part\Part;
use App\Models\User;
use App\Models\Vote;
use App\Services\Check\Enums\PartError;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * @param array<string, mixed> $settings
 * @return array<string, mixed>
 */
function partListRule(string $type, string $operator, array $settings = []): array
{
    return ['tableFilters' => ['queryBuilder' => ['rules' => [
        'rule' => ['type' => $type, 'data' => ['operator' => $operator, 'settings' => $settings]],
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

it('includes parts with no value in a negated filter', function (string $column, string $operator, string $value, string $other) {
    $matching = Part::factory()->create([$column => $value]);
    $different = Part::factory()->create([$column => $other]);
    $empty = Part::factory()->create([$column => null]);
    $settings = $operator === 'is' ? ['values' => [$value]] : ['text' => $value];

    Livewire::withQueryParams(partListRule($column, $operator, $settings))
        ->test(PartListTable::class)
        ->assertCountTableRecords(1)
        ->assertCanSeeTableRecords([$matching]);

    Livewire::withQueryParams(partListRule($column, "{$operator}.inverse", $settings))
        ->test(PartListTable::class)
        ->assertCountTableRecords(2)
        ->assertCanSeeTableRecords([$different, $empty]);
})->with([
    ['type_qualifier', 'is', 'Alias', 'Physical_Colour'],
    ['category', 'is', 'Brick', 'Plate'],
    ['bfc', 'is', 'CCW', 'CW'],
    ['cmdline', 'contains', '-c1', '-c2'],
    ['cmdline', 'startsWith', '-c1', '-c2'],
    ['cmdline', 'endsWith', '-c1', '-c2'],
    ['cmdline', 'equals', '-c1', '-c2'],
]);

it('lists every part when a negated filter has no values', function () {
    Part::factory()->create();
    Part::factory()->create(['bfc' => null]);

    Livewire::withQueryParams(partListRule('bfc', 'is.inverse', ['values' => []]))
        ->test(PartListTable::class)
        ->assertCountTableRecords(2);
});

it('links to the parts by an author', function () {
    $part = Part::factory()->create();
    Part::factory()->create();

    parse_str(parse_url(PartListTable::authorUrl($part->user), PHP_URL_QUERY), $query);

    Livewire::withQueryParams($query)
        ->test(PartListTable::class)
        ->assertCountTableRecords(1)
        ->assertCanSeeTableRecords([$part]);
});

it('filters on the history author and names them by author string', function () {
    $author = User::factory()->create();
    $part = Part::factory()->create();
    $part->history()->create(['user_id' => $author->id, 'comment' => 'Fixed']);
    Part::factory()->create();

    Livewire::withQueryParams(partListRule('hist_user', 'is', ['values' => [$author->id]]))
        ->test(PartListTable::class)
        ->assertCountTableRecords(1)
        ->assertCanSeeTableRecords([$part])
        ->assertSee($author->fresh()->author_string);
});

it('filters on check messages, reading the options once and ignoring checks that no longer exist', function () {
    $part = Part::factory()->create();
    $retiredOnly = Part::factory()->create();
    $part->check_messages()->create(['check' => PartError::BfcNotCcw]);
    DB::table('check_messages')->insert(['part_id' => $retiredOnly->id, 'check_type' => 'errors', 'check' => 'retired.check']);
    $settings = ['values' => [PartError::BfcNotCcw->value]];

    DB::flushQueryLog();
    DB::enableQueryLog();
    Livewire::withQueryParams(partListRule('check_messages', 'is', $settings))
        ->test(PartListTable::class)
        ->assertCountTableRecords(1)
        ->assertCanSeeTableRecords([$part]);
    $optionQueries = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'select distinct `check_type`'));
    DB::disableQueryLog();

    expect($optionQueries)->toHaveCount(1);

    Livewire::withQueryParams(partListRule('check_messages', 'is.inverse', $settings))
        ->test(PartListTable::class)
        ->assertCountTableRecords(1)
        ->assertCanSeeTableRecords([$retiredOnly]);
});

it('filters on the part name without its folders', function (string $operator, string $text, array $expected) {
    $filenames = ['parts/3001.dat', 'parts/s/3001s01.dat', 'p/48/4-4edge.dat', 'parts/93001.dat'];
    $parts = collect($filenames)
        ->mapWithKeys(fn (string $filename) => [$filename => Part::factory()->create(['filename' => $filename])]);

    Livewire::withQueryParams(partListRule('filename', $operator, ['text' => $text]))
        ->test(PartListTable::class)
        ->assertCountTableRecords(count($expected))
        ->assertCanSeeTableRecords($parts->only($expected));

    Livewire::withQueryParams(partListRule('filename', "{$operator}.inverse", ['text' => $text]))
        ->test(PartListTable::class)
        ->assertCountTableRecords(count($filenames) - count($expected))
        ->assertCanSeeTableRecords($parts->except($expected));
})->with([
    'starts with' => ['startsWith', '3001', ['parts/3001.dat', 'parts/s/3001s01.dat']],
    'starts with a backslash path' => ['startsWith', 's\3001', ['parts/3001.dat', 'parts/s/3001s01.dat']],
    'starts with a slash path' => ['startsWith', '48/4-4', ['p/48/4-4edge.dat']],
    'contains' => ['contains', '3001', ['parts/3001.dat', 'parts/s/3001s01.dat', 'parts/93001.dat']],
    'contains a folder' => ['contains', 'parts', []],
    'ends with' => ['endsWith', '3001.dat', ['parts/3001.dat', 'parts/93001.dat']],
    'equals' => ['equals', '3001.dat', ['parts/3001.dat']],
]);
