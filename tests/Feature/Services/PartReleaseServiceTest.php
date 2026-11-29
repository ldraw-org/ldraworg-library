<?php

use App\Models\Part\PartRelease;
use App\Services\PartReleaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake();
    Storage::fake('library-media');
});

it('caches the current release with its image media but not its view images', function () {
    $release = PartRelease::factory()->create(['enabled' => true]);
    $release->addMedia(UploadedFile::fake()->image('update.png'))->toMediaCollection('image');
    $release->addMedia(UploadedFile::fake()->image('3001.png'))->toMediaCollection('view');

    $current = app(PartReleaseService::class)->currentRelease();

    DB::enableQueryLog();
    expect($current->id)->toBe($release->id)
        ->and($current->media->pluck('collection_name')->all())->toBe(['image'])
        ->and($current->getFirstMediaUrl('image', 'card'))->not->toBe('')
        ->and(DB::getQueryLog())->toBeEmpty();
});
