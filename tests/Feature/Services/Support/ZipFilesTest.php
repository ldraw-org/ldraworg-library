<?php

use App\Models\Part\Part;
use App\Models\Part\PartRelease;
use App\Services\Support\ZipFiles;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake();
    Storage::fake('library-media');
});

it('dates release zip entries by their release without loading release media', function () {
    $previous = PartRelease::factory()->create(['created_at' => '2026-01-01 00:00:00']);
    $release = PartRelease::factory()->create(['created_at' => '2026-02-01 00:00:00']);
    $old = Part::factory()->official($previous)->create();
    $new = Part::factory()->official($release)->create();
    Storage::put('staging/notes.txt', 'notes');
    Storage::makeDirectory('staging');

    $mediaQueries = 0;
    DB::listen(function (QueryExecuted $query) use (&$mediaQueries): void {
        if (str_contains($query->sql, '`media`')) {
            $mediaQueries++;
        }
    });

    app(ZipFiles::class)->releaseZips($release, [], 'staging/notes.txt', false, Storage::path('staging'));

    expect($mediaQueries)->toBe(0);

    $complete = new ZipArchive();
    $complete->open(Storage::path('staging/complete.zip'));
    expect($complete->statName("ldraw/{$old->filename}")['mtime'])->toBe($previous->created_at->getTimestamp())
        ->and($complete->statName("ldraw/{$new->filename}")['mtime'])->toBe($release->created_at->getTimestamp());
    $complete->close();

    $update = new ZipArchive();
    $update->open(Storage::path("staging/lcad{$release->short}.zip"));
    expect($update->statName("ldraw/{$new->filename}"))->not->toBeFalse()
        ->and($update->statName("ldraw/{$old->filename}"))->toBeFalse();
    $update->close();
});
