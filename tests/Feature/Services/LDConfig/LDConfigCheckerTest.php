<?php

use App\Models\AltEdgeOverride;
use App\Models\Part\Part;
use App\Services\LDConfig\LDConfigChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('finds no errors in a well formed file', function () {
    expect(app(LDConfigChecker::class)->errors(ldconfigText()))->toBe([]);
});

it('reports whole-file errors', function (string $text, string $error) {
    expect(app(LDConfigChecker::class)->errors($text))->toBe([$error]);
})->with([
    'an invalid line' => [ldconfigText(extra: ['0 !COLOUR Bad CODE x']), 'Invalid lines: 12'],
    'a Name: for another file' => [ldconfigText(name: 'LDCfgalt.ldr'), 'The Name: line must be "0 Name: LDConfig.ldr"'],
    'no colour definitions line' => [str_replace("0 // Colour definitions\n", '', ldconfigText()), 'The "0 // Colour definitions" line is missing: LDCfgalt.ldr puts its notes in place of everything above it'],
    'a duplicate code' => [ldconfigText(extra: ['0 !COLOUR Red CODE 1 VALUE #B40000 EDGE #333333']), 'CODE 1 is used more than once, on lines 8, 12'],
    'a duplicate name in another case' => [ldconfigText(extra: ['0 !COLOUR BLUE CODE 2 VALUE #00852B EDGE #333333']), 'Colour name blue is used more than once, on lines 8, 12'],
    'a duplicate avatar category' => [ldconfigText(extra: ['0 !AVATAR CATEGORY "Brick" DESCRIPTION "Other" PART 1 0 0 0 1 0 0 0 1 "3002.dat"']), 'Avatar category brick is used more than once, on lines 11, 12'],
    'an edge code that is not defined' => [ldconfigText(extra: ['0 !COLOUR Red CODE 4 VALUE #B40000 EDGE 5']), 'EDGE 5 of Red on line 12 is not a defined colour code'],
]);

it('gives line numbers as edited after runs of blank lines', function () {
    $text = ldconfigText(extra: ['', '', '', '0 !COLOUR Bad CODE x']);

    expect(app(LDConfigChecker::class)->errors($text))->toBe(['Invalid lines: 15']);
});

it('finds no warnings when the file is dated and its avatars use library parts', function () {
    Part::factory()->inPartsFolder()->create(['filename' => 'parts/3001.dat']);

    $warnings = app(LDConfigChecker::class)->warnings(ldconfigText(update: '2026-12-13'), ldconfigText(extra: ['0 // old']));

    expect($warnings)->toBe([]);
});

it('warns when a changed file keeps its update date', function () {
    $warnings = app(LDConfigChecker::class)->warnings(ldconfigText(extra: ['0 // new comment']), ldconfigText());

    expect($warnings)->toBe(['LDConfig.ldr was changed but its !LDRAW_ORG Configuration UPDATE date is still 2026-05-29']);
});

it('warns when an edit changes the value of or removes a colour with an approved edge', function () {
    AltEdgeOverride::factory()->create(['code' => 0, 'edge' => '#ABCDEF']);
    AltEdgeOverride::factory()->create(['code' => 1, 'edge' => '#123456']);
    $new = str_replace(
        ['VALUE #1B2A34', "0 !COLOUR Blue CODE 1 VALUE #1E5AA8 EDGE #333333\n", 'UPDATE 2026-05-29'],
        ['VALUE #000000', '', 'UPDATE 2026-12-13'],
        ldconfigText()
    );

    $warnings = app(LDConfigChecker::class)->warnings($new, ldconfigText());

    expect($warnings)->toBe([
        'Black (CODE 0) changes VALUE from #1B2A34 to #000000; its approved LDCfgalt edge #ABCDEF still applies',
        'Blue (CODE 1) is removed but keeps its approved LDCfgalt edge exception until that is deleted',
    ]);
});

it('warns about a new or changed avatar whose part is not in the library but not an unchanged one', function () {
    $old = ldconfigText(extra: ['0 !AVATAR CATEGORY "Plate" DESCRIPTION "Plate" PART 1 0 0 0 1 0 0 0 1 "3024.dat"']);
    $new = str_replace(['"3024.dat"', 'UPDATE 2026-05-29'], ['"3023.dat"', 'UPDATE 2026-12-13'], $old);

    $warnings = app(LDConfigChecker::class)->warnings($new, $old);

    expect($warnings)->toBe(['Avatar Plate uses 3023.dat, which is not in the parts folder of the library']);
});
