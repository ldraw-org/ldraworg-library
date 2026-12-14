<?php

use App\Services\LDConfig\Enums\AltEdgeRule;
use App\Services\Parser\ParsedPartCollection;

it('works out the LDCfgalt edge from the colour definition', function (string $line, AltEdgeRule $rule, string $edge) {
    $colour = new ParsedPartCollection($line)->first();

    $found = AltEdgeRule::for($colour);

    expect($found)->toBe($rule);
    expect($found->edge($colour['value'], $colour['edge']))->toBe($edge);
})->with([
    'solid above 25% lightness is lowered' => ['0 !COLOUR Blue CODE 1 VALUE #1E5AA8 EDGE #333333', AltEdgeRule::Solid, '#16437D'],
    'solid below 25% lightness is raised' => ['0 !COLOUR Black CODE 0 VALUE #1B2A34 EDGE #808080', AltEdgeRule::Solid, '#2C4556'],
    'transparent is kept' => ['0 !COLOUR Trans_Red CODE 36 VALUE #C91A09 EDGE #880000 ALPHA 128', AltEdgeRule::Transparent, '#880000'],
    'transparent rubber is kept' => ['0 !COLOUR Rubber_Trans_Red CODE 66 VALUE #C91A09 EDGE #880000 ALPHA 128 RUBBER', AltEdgeRule::Transparent, '#880000'],
    'chrome is kept' => ['0 !COLOUR Chrome_Gold CODE 334 VALUE #DFC176 EDGE #C29F4A CHROME', AltEdgeRule::Chrome, '#C29F4A'],
    'glitter is kept' => ['0 !COLOUR Glitter_Purple CODE 129 VALUE #640061 EDGE #280025 MATERIAL GLITTER VALUE #8C00FF FRACTION 0.3 VFRACTION 0.4 SIZE 1', AltEdgeRule::Glitter, '#280025'],
    'speckle is kept' => ['0 !COLOUR Speckle_Black_Silver CODE 132 VALUE #000000 EDGE #898788 MATERIAL SPECKLE VALUE #898788 FRACTION 0.4 MINSIZE 1 MAXSIZE 3', AltEdgeRule::Speckle, '#898788'],
    'matte metallic has no rule and is kept' => ['0 !COLOUR Matte_Gold CODE 999 VALUE #B5A26A EDGE #333333 MATTE_METALLIC', AltEdgeRule::MatteMetallic, '#333333'],
    'main colour is kept' => ['0 !COLOUR Main_Colour CODE 16 VALUE #FFFF80 EDGE #333333', AltEdgeRule::InternalCommonMaterial, '#333333'],
    'pearl is lowered by 10' => ['0 !COLOUR Pearl_Gold CODE 297 VALUE #AA7F2E EDGE #333333 PEARLESCENT', AltEdgeRule::Pearl, '#826123'],
    'metallic is raised by 10' => ['0 !COLOUR Metallic_Silver CODE 80 VALUE #767676 EDGE #333333 METAL', AltEdgeRule::Metallic, '#909090'],
    'a metal internal material is raised by 10' => ['0 !COLOUR Magnet CODE 493 VALUE #656761 EDGE #333333 METAL', AltEdgeRule::Metallic, '#7F817A'],
    'rubber is lowered by 20' => ['0 !COLOUR Rubber_Red CODE 10004 VALUE #B40000 EDGE #333333 RUBBER', AltEdgeRule::Rubber, '#4E0000'],
    'rubber stops at black' => ['0 !COLOUR Rubber_Black CODE 256 VALUE #212121 EDGE #595959 RUBBER', AltEdgeRule::Rubber, '#000000'],
    'fabric is lowered by 10' => ['0 !COLOUR Canvas_Red CODE 20004 VALUE #B40000 EDGE #333333 MATERIAL FABRIC CANVAS', AltEdgeRule::Fabric, '#810000'],
    'modulex is lowered by 10' => ['0 !COLOUR Modulex_Red CODE 30013 VALUE #B52C20 EDGE #333333', AltEdgeRule::Modulex, '#8A2118'],
    'dark modulex foil is 50% grey' => ['0 !COLOUR Modulex_Foil_Black CODE 30081 VALUE #34434D EDGE #333333', AltEdgeRule::ModulexFoil, '#808080'],
    'light modulex foil is 75% grey' => ['0 !COLOUR Modulex_Foil_Light_Grey CODE 30083 VALUE #9C9C9C EDGE #333333', AltEdgeRule::ModulexFoil, '#C0C0C0'],
    'fluorescent paint is raised by 10' => ['0 !COLOUR Fluorescent_Red_Ink CODE 332 VALUE #FF0000 EDGE #333333', AltEdgeRule::Fluorescent, '#FF3333'],
]);
