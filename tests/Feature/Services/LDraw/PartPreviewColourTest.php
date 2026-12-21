<?php

use App\Enums\PartType;
use App\Enums\PreviewRotation;
use App\Models\LdrawColour;
use App\Models\Part\Part;
use App\Services\LDraw\LDrawModelMaker;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('applies a known preview colour only to the outer reference', function (?string $hint, int $expected) {
    LdrawColour::factory()->create(['code' => 0, 'name' => 'Black']);
    LdrawColour::factory()->create(['code' => 4, 'name' => 'Red']);
    LdrawColour::factory()->create(['code' => 24, 'name' => 'Edge_Colour']);
    $part = Part::factory()->official()->withBody('3 16 0 0 0 10 0 0 0 0 10')->create([
        'type' => PartType::Part, 'filename' => 'parts/example.dat',
        'preview' => PreviewRotation::Y180, 'cmdline' => $hint,
    ]);

    $mpd = app(LDrawModelMaker::class)->partMpd($part);

    expect(explode("\r\n", $mpd)[1])->toBe("1 {$expected} 0 0 0 -1 0 0 0 1 0 0 0 -1 example.dat");
    expect($mpd)->toContain("0 FILE example.dat\r\n".$part->get());
    expect(PreviewRotation::Y180->ldrawString())->toBe('0 !PREVIEW 16 0 0 0 -1 0 0 0 1 0 0 0 -1');
    expect(PreviewRotation::Y180->commandString())->toBe('1 16 0 0 0 -1 0 0 0 1 0 0 0 -1');
})->with([
    'black' => ['-c0', 0],
    'red' => ['-c4', 4],
    'no hint' => [null, 16],
    'edge colour' => ['-c24', 16],
    'unknown colour' => ['-c999999', 16],
    'multiple hints' => ['-c4 -c0', 16],
    'extra options' => ['-c0 extra', 16],
]);
