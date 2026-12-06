<?php

use App\Enums\PartType;
use App\Models\LdrawColour;
use App\Models\Part\Part;
use App\Services\LDConfig\ColourImageGenerator;
use App\Services\LDConfig\ColourLookup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake();
    Storage::fake(config('media-library.disk_name'));
    Storage::put('library/official/LDConfig.ldr', implode("\n", [
        '0 !COLOUR Main_Colour CODE 16 VALUE #FFFF80 EDGE #333333',
        '0 !COLOUR Red CODE 4 VALUE #B40000 EDGE #333333',
        '0 !COLOUR Edge_Colour CODE 24 VALUE #7F7F7F EDGE #333333',
    ]));
});

function createColourBrick(): void
{
    Part::factory()
        ->official()
        ->withBody('4 16 -20 0 -20 20 0 -20 20 0 20 -20 0 20')
        ->create(['type' => PartType::Part, 'filename' => 'parts/3003.dat']);
}

/**
 * Whether any pixel of the colour's stored image passes the test.
 */
function colourImageHas(LdrawColour $colour, callable $test): bool
{
    $image = imagecreatefrompng($colour->getFirstMediaPath('image'));
    for ($x = 0; $x < imagesx($image); $x++) {
        for ($y = 0; $y < imagesy($image); $y++) {
            ['red' => $r, 'green' => $g, 'blue' => $b, 'alpha' => $a] = imagecolorsforindex($image, imagecolorat($image, $x, $y));
            if ($a < 64 && $test($r, $g, $b)) {
                return true;
            }
        }
    }

    return false;
}

it('renders each colour on the brick and lists the image with the colour definitions', function () {
    createColourBrick();
    $red = LdrawColour::factory()->create(['code' => 4, 'name' => 'Red', 'value' => '#B40000', 'edge' => '#333333']);
    $edge = LdrawColour::factory()->create(['code' => 24, 'name' => 'Edge_Colour', 'value' => '#7F7F7F', 'edge' => '#333333']);
    expect(app(ColourLookup::class)->definitions()[4]['image'])->toBeNull();

    app(ColourImageGenerator::class)->generate();

    $isGrey = fn (int $r, int $g, int $b) => $r > 60 && $r < 160 && abs($r - $g) < 8 && abs($g - $b) < 8;
    $isYellow = fn (int $r, int $g, int $b) => $r > 150 && $g > 150 && $b < $r - 50;
    expect(colourImageHas($red->fresh(), fn (int $r, int $g, int $b) => $r > 100 && $g < 50 && $b < 50))->toBeTrue()
        // LDView would draw the edge colour code in the main colour
        ->and(colourImageHas($edge->fresh(), $isGrey))->toBeTrue()
        ->and(colourImageHas($edge->fresh(), $isYellow))->toBeFalse()
        ->and(app(ColourLookup::class)->definitions()[4]['image'])->toBe($red->fresh()->getFirstMediaUrl('image'));
});

it('renders a colour again only when its look changes', function () {
    createColourBrick();
    $colour = LdrawColour::factory()->create(['code' => 4, 'name' => 'Red', 'value' => '#B40000', 'edge' => '#333333']);
    $generator = app(ColourImageGenerator::class);
    $generator->generate();
    $firstImage = $colour->fresh()->getFirstMedia('image')->id;

    $colour->update(['name' => 'Bright_Red']);
    $generator->generate();
    expect($colour->fresh()->getFirstMedia('image')->id)->toBe($firstImage);

    $colour->update(['value' => '#C91A09']);
    $generator->generate();
    expect($colour->fresh()->getFirstMedia('image')->id)->not->toBe($firstImage)
        ->and($colour->fresh()->getMedia('image'))->toHaveCount(1);
});

it('renders nothing without the brick', function () {
    $colour = LdrawColour::factory()->create(['code' => 4]);

    app(ColourImageGenerator::class)->generate();

    expect($colour->fresh()->hasMedia('image'))->toBeFalse();
});
