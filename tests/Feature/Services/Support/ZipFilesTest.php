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
    foreach (['CAreadme.txt', 'CAlicense.txt', 'CAlicense4.txt'] as $file) {
        Storage::put("library/official/{$file}", 'text');
    }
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

/**
 * @return list<string>
 */
function unofficialZipEntries(): array
{
    $zip = new ZipArchive();
    $zip->open(Storage::path(ZipFiles::UNOFFICIAL_ZIP));
    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = $zip->getNameIndex($i);
    }
    $zip->close();
    sort($names);

    return $names;
}

it('rebuilds the unofficial zip over the existing one without leaving a build file', function () {
    Storage::put(ZipFiles::UNOFFICIAL_ZIP, 'stale zip');
    $unofficial = Part::factory()->unofficial()->create();
    Part::factory()->official()->create();

    app(ZipFiles::class)->rebuildUnofficialZip();

    expect(unofficialZipEntries())->toBe(['CAlicense.txt', 'CAlicense4.txt', 'CAreadme.txt', $unofficial->filename])
        ->and(Storage::files('library/unofficial'))->toBe([ZipFiles::UNOFFICIAL_ZIP]);
});

it('removes an entry from the unofficial zip by filename alone', function () {
    $kept = Part::factory()->unofficial()->create();
    $removed = Part::factory()->unofficial()->create();
    app(ZipFiles::class)->rebuildUnofficialZip();

    app(ZipFiles::class)->unofficialZip(oldfilename: $removed->filename);

    expect(unofficialZipEntries())->toContain($kept->filename)
        ->not->toContain($removed->filename);
});
