<?php

use App\Enums\PartType;
use App\Models\Part\Part;
use App\Services\LDraw\LDrawModelMaker;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('separates the first embedded part from the final model reference', function (string $ending) {
    Part::factory()->official()->withBody('3 16 0 0 0 10 0 0 0 0 10')->create([
        'type' => PartType::Part, 'filename' => 'parts/sample.dat',
    ]);

    $line = '1 0 0 0 0 1 0 0 0 1 0 0 0 1 sample.dat';
    $mpd = app(LDrawModelMaker::class)->modelMpd("0 FILE example.ldr\r\n".$line.$ending);

    expect($mpd)->toContain($line."\r\n0 FILE sample.dat\r\n");
})->with([[''], ["\r\n"], ["\n"], ["\r"]]);
