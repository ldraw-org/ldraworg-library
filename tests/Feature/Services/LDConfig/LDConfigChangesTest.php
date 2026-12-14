<?php

use App\Services\LDConfig\LDConfigChanges;

it('describes nothing when only spacing changed', function () {
    $new = str_replace('CODE 1 VALUE', 'CODE   1   VALUE', ldconfigText());

    expect(app(LDConfigChanges::class)->describe(ldconfigText(), $new))->toBe([]);
});

it('describes added, removed and changed colours by code', function () {
    $old = ldconfigText(extra: ['0 !COLOUR Red CODE 4 VALUE #B40000 EDGE #333333']);
    $new = str_replace(
        '0 !COLOUR Blue CODE 1 VALUE #1E5AA8 EDGE #333333',
        '0 !COLOUR Bright_Blue CODE 1 VALUE #1E5AA9 EDGE #333333 ALPHA 128 METAL',
        ldconfigText(extra: ['0 !COLOUR Green CODE 2 VALUE #00852B EDGE #333333']),
    );

    expect(app(LDConfigChanges::class)->describe($old, $new))->toBe([
        'Changed colour Bright_Blue (CODE 1): renamed from Blue, VALUE #1E5AA8 → #1E5AA9, ALPHA none → 128, material none → METAL',
        'Added colour Green (CODE 2)',
        'Removed colour Red (CODE 4)',
    ]);
});

it('describes added, removed and changed avatars by category', function () {
    $old = ldconfigText(extra: ['0 !AVATAR CATEGORY "Plate" DESCRIPTION "Plate" PART 1 0 0 0 1 0 0 0 1 "3024.dat"']);
    $new = str_replace(
        'DESCRIPTION "Brick" PART 1 0 0 0 1 0 0 0 1 "3001.dat"',
        'DESCRIPTION "Bricks" PART 1 0 0 0 1 0 0 0 1 "3003.dat"',
        ldconfigText(extra: ['0 !AVATAR CATEGORY "Tile" DESCRIPTION "Tile" PART 1 0 0 0 1 0 0 0 1 "3070b.dat"']),
    );

    expect(app(LDConfigChanges::class)->describe($old, $new))->toBe([
        'Changed avatar Brick: part 3001.dat → 3003.dat, description Brick → Bricks',
        'Added avatar Tile (3070b.dat)',
        'Removed avatar Plate (3024.dat)',
    ]);
});

it('counts other lines that were added or removed', function () {
    $new = str_replace('UPDATE 2026-05-29', 'UPDATE 2026-12-13', ldconfigText(extra: ['0 // A comment']));

    expect(app(LDConfigChanges::class)->describe(ldconfigText(), $new))->toBe([
        '3 other lines (header or comments) added or removed',
    ]);
});
