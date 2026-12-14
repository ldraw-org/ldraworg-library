<?php

use App\Models\Avatar;
use App\Services\LDConfig\AvatarImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake();
});

it('imports the avatars in LDConfig and deletes the ones no longer in it', function () {
    Avatar::create(['category' => 'Plate', 'description' => 'Plate', 'part' => '3024.dat', 'matrix' => '1 0 0 0 1 0 0 0 1']);
    Avatar::create(['category' => 'Brick', 'description' => 'Old', 'part' => '3005.dat', 'matrix' => '1 0 0 0 1 0 0 0 1']);
    Storage::put('library/official/LDConfig.ldr', ldconfigText());

    app(AvatarImporter::class)->import();

    expect(Avatar::all()->map->only(['category', 'description', 'part'])->all())
        ->toBe([['category' => 'Brick', 'description' => 'Brick', 'part' => '3001.dat']]);
});

it('keeps the stored avatars when LDConfig has none', function () {
    Avatar::create(['category' => 'Plate', 'description' => 'Plate', 'part' => '3024.dat', 'matrix' => '1 0 0 0 1 0 0 0 1']);
    Storage::put('library/official/LDConfig.ldr', '0 LDraw.org Configuration File');

    app(AvatarImporter::class)->import();

    expect(Avatar::pluck('category')->all())->toBe(['Plate']);
});
