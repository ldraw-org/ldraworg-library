<?php

use App\Services\LDConfig\LDCfgaltGenerator;

/**
 * The LDCfgalt notes the generator puts in place of LDConfig's.
 *
 * @return list<string>
 */
function ldcfgaltNotes(): array
{
    return [
        '0 // * All of the colour values are the same as in ldconfig.ldr.',
        '0 // * All of the edge colours, that are coloured in ldconfig.ldr, are the same.',
        '0 // * Edge colours for Solid were calculated the following way:',
        '0 //   If the lightness value L in the HSL colours system was above 25%, the edge value was',
        '0 //   lowered by 10 percentage points. If the value was below 25%, the value was raised by',
        '0 //   10 percentage points.',
        '0 // * Edge colours for Pearl were lowered by 10 percentage points.',
        '0 // * Edge colours for Metallic were raised by 10 percentage points.',
        '0 // * Edge colours for Rubber, except transparent, were lowered by 20 percentage points.',
        '0 // * Edge colours for Fabric were lowered by 10 percentage points.',
        '0 // * Edge colours for Fluorescent Paint were raised by 10 percentage points.',
        '0 // * Edge colours for Modulex were lowered by 10 percentage points, except for foil colours.',
        '0 // * Edge colours for Modulex foil are #808080 if the perceived brightness (Rec. 709 luma)',
        '0 //   of the colour is below 50%, otherwise #C0C0C0.',
        '0 // * Edge colours for Internal Common Material are the same, or if changed, raised by 10 percentage points.',
    ];
}

it('builds LDCfgalt from LDConfig with its own name, notes and edges', function () {
    $ldconfig = implode("\n", [
        '0 LDraw.org Configuration File',
        '0 Name: LDConfig.ldr',
        '0 Author: LDraw.org',
        '0 !LDRAW_ORG Configuration UPDATE 2026-05-29',
        '',
        '0 // Last update: Added Red',
        '',
        '0 // * Notes that only apply to LDConfig',
        '',
        '0 // Colour definitions',
        '0 // LDraw Solid Colours',
        '0                              // LEGOID  23 - Bright Blue',
        '0 !COLOUR Blue                 CODE   1   VALUE #1E5AA8   EDGE #333333',
        '',
        '',
        '',
        '0 // LDraw Rubber Colours',
        '0 !COLOUR Rubber_Red           CODE 10004 VALUE #B40000   EDGE #333333   RUBBER',
        '0 !COLOUR Trans_Red            CODE  36   VALUE #C91A09   EDGE #880000   ALPHA 128',
        '',
        '0 !AVATAR CATEGORY "Brick" DESCRIPTION "Brick" PART 1 0 0 0 1 0 0 0 1 "3001.dat"',
    ]);

    $ldcfgalt = app(LDCfgaltGenerator::class)->generate($ldconfig);

    expect($ldcfgalt)->toBe(implode("\n", [
        '0 LDraw.org Configuration File',
        '0 Name: LDCfgalt.ldr',
        '0 Author: LDraw.org',
        '0 !LDRAW_ORG Configuration UPDATE 2026-05-29',
        '',
        ...ldcfgaltNotes(),
        '',
        '',
        '0 // Colour definitions',
        '0 // LDraw Solid Colours',
        '0                              // LEGOID  23 - Bright Blue',
        '0 !COLOUR Blue                 CODE   1   VALUE #1E5AA8   EDGE #16437D',
        '',
        '',
        '',
        '0 // LDraw Rubber Colours',
        '0 !COLOUR Rubber_Red           CODE 10004 VALUE #B40000   EDGE #4E0000   RUBBER',
        '0 !COLOUR Trans_Red            CODE  36   VALUE #C91A09   EDGE #880000   ALPHA 128',
        '',
        '0 !AVATAR CATEGORY "Brick" DESCRIPTION "Brick" PART 1 0 0 0 1 0 0 0 1 "3001.dat"',
    ]));
});

it('uses an approved edge in place of the rule edge', function () {
    $ldconfig = implode("\n", [
        '0 Name: LDConfig.ldr',
        '',
        '0 // Colour definitions',
        '0 !COLOUR Blue CODE 1 VALUE #1E5AA8 EDGE #333333',
        '0 !COLOUR Red CODE 4 VALUE #B40000 EDGE #333333',
    ]);

    $ldcfgalt = app(LDCfgaltGenerator::class)->generate($ldconfig, [4 => '#ABCDEF']);

    expect($ldcfgalt)->toEndWith(implode("\n", [
        '0 !COLOUR Blue CODE 1 VALUE #1E5AA8 EDGE #16437D',
        '0 !COLOUR Red CODE 4 VALUE #B40000 EDGE #ABCDEF',
    ]));
});

it('keeps Windows line endings', function () {
    $ldconfig = implode("\r\n", [
        '0 LDraw.org Configuration File',
        '0 Name: LDConfig.ldr',
        '',
        '0 // Colour definitions',
        '0 !COLOUR Blue CODE 1 VALUE #1E5AA8 EDGE #333333',
    ]);

    $ldcfgalt = app(LDCfgaltGenerator::class)->generate($ldconfig);

    expect($ldcfgalt)->toBe(implode("\r\n", [
        '0 LDraw.org Configuration File',
        '0 Name: LDCfgalt.ldr',
        '',
        ...ldcfgaltNotes(),
        '',
        '',
        '0 // Colour definitions',
        '0 !COLOUR Blue CODE 1 VALUE #1E5AA8 EDGE #16437D',
    ]));
});
