<?php

use App\Models\Part\Part;
use App\Services\LDraw\LDrawModelMaker;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('starts the first embedded file on its own line', function (string $ending) {
    Part::factory()->official()->create(['filename' => 'parts/sample.dat']);
    $line = '1 0 0 0 0 1 0 0 0 1 0 0 0 1 sample.dat';

    expect(app(LDrawModelMaker::class)->modelMpd($line . $ending))
        ->toStartWith("{$line}\r\n0 FILE sample.dat\r\n");
})->with([
    'no final newline' => '',
    'unix final newline' => "\n",
    'dos final newline' => "\r\n",
]);
