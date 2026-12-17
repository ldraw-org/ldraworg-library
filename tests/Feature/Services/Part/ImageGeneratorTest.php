<?php

use App\Enums\PartType;
use App\Models\Part\Part;
use App\Services\Part\ImageGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake();
    Storage::fake(config('media-library.disk_name'));
    Storage::put('library/official/LDConfig.ldr', '0 !COLOUR Main_Colour CODE 16 VALUE #FFFF80 EDGE #333333');
});

it('stores a blank render and its thumbnail as fully transparent', function () {
    $part = Part::factory()
        ->official()
        ->withBody('0 // nothing to draw')
        ->create(['type' => PartType::Part, 'filename' => 'parts/empty.dat']);

    app(ImageGenerator::class)->regenerateImage($part);

    $part = $part->fresh();
    foreach ([$part->getFirstMediaPath('image'), $part->getFirstMediaPath('image', 'thumb')] as $path) {
        $image = imagecreatefrompng($path);
        imagepalettetotruecolor($image);
        $visiblePixels = 0;
        for ($x = 0; $x < imagesx($image); $x++) {
            for ($y = 0; $y < imagesy($image); $y++) {
                if (imagecolorat($image, $x, $y) >> 24 !== 127) {
                    $visiblePixels++;
                }
            }
        }
        expect($visiblePixels)->toBe(0);
    }
});
