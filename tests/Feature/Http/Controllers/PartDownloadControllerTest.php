<?php

use App\Models\Part\Part;
use App\Models\Part\PartRelease;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $release = PartRelease::factory()->create(['created_at' => '2026-02-01 00:00:00']);
    Part::factory()->official($release)->create(['filename' => 'parts/3001.dat']);
    $this->url = route('part.download', ['library' => 'official', 'filename' => 'parts/3001.dat']);
});

it('dates a download in GMT, as HTTP requires', function () {
    $this->get($this->url)
        ->assertOk()
        ->assertHeader('Last-Modified', 'Sun, 01 Feb 2026 00:00:00 GMT');
});

it('answers that an unchanged part is not modified', function () {
    $this->get($this->url, ['If-Modified-Since' => 'Sun, 01 Feb 2026 00:00:00 GMT'])
        ->assertStatus(304);
});
