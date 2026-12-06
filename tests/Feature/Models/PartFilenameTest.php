<?php

use App\Models\Part\Part;
use App\Models\Part\PartRelease;
use App\Models\RebrickablePart;
use App\Services\Part\Release\PartReleaser;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('refuses to change the filename of an official part', function (string $newFilename) {
    $part = Part::factory()->official()->create(['filename' => 'parts/3001.dat']);

    expect(fn () => $part->filename = $newFilename)
        ->toThrow(LogicException::class, 'The filename of official part parts/3001.dat cannot be changed');
})->with(['parts/3002.dat', 'parts/3001.DAT']);

it('refuses to update the filename of an official part', function () {
    $part = Part::factory()->official()->create(['filename' => 'parts/3001.dat']);

    expect(fn () => $part->update(['filename' => 'parts/3002.dat']))->toThrow(LogicException::class);

    expect($part->fresh()->filename)->toBe('parts/3001.dat');
});

it('refuses to rename an unofficial part in the same save that makes it official', function () {
    $part = Part::factory()->unofficial()->create(['filename' => 'parts/3001.dat']);
    $part->part_release_id = PartRelease::factory()->create()->id;

    expect(fn () => $part->filename = 'parts/3002.dat')->toThrow(LogicException::class);
});

it('lets an unofficial part be renamed', function () {
    $part = Part::factory()->unofficial()->create(['filename' => 'parts/3001.dat']);

    $part->update(['filename' => 'parts/3002.dat']);

    expect($part->fresh()->filename)->toBe('parts/3002.dat');
});

it('keeps the official filename when a fix is released', function () {
    $official = Part::factory()->official()->withFix()->create(['filename' => 'parts/3001.dat']);
    $fix = $official->unofficial_part;
    $fix->update(['description' => 'Brick 2 x 4 fixed']);

    $officialId = invade(app(PartReleaser::class))->releaseFix($fix->fresh(), PartRelease::factory()->create());

    expect($officialId)->toBe($official->id)
        ->and($official->fresh())
        ->filename->toBe('parts/3001.dat')
        ->description->toBe('Brick 2 x 4 fixed');
});

it('keeps the official part\'s Rebrickable link when the released fix has none', function () {
    $rbPart = RebrickablePart::create(['number' => '3001pr9999', 'name' => 'Chosen']);
    $official = Part::factory()->official()->withFix()->create([
        'filename' => 'parts/3001.dat',
        'rebrickable_part_id' => $rbPart->id,
        'rebrickable_part_manual' => true,
    ]);

    invade(app(PartReleaser::class))->releaseFix($official->unofficial_part->fresh(), PartRelease::factory()->create());

    expect($official->fresh())
        ->rebrickable_part_id->toBe($rbPart->id)
        ->rebrickable_part_manual->toBeTrue();
});
