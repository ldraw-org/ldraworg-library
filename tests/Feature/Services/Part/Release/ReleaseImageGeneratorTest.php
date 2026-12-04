<?php

use App\Models\Part\PartRelease;
use App\Services\Part\Release\ReleaseImageGenerator;
use App\Services\PartReleaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('refreshes the cached current release once its image is attached', function () {
    Storage::fake(config('media-library.disk_name'));
    $release = PartRelease::factory()->create(['name' => '2008-01', 'short' => '0801', 'enabled' => true]);
    $releaseService = app(PartReleaseService::class);
    expect($releaseService->currentRelease()->getFirstMediaUrl('image', 'card'))->toBe('');

    app(ReleaseImageGenerator::class)->handle($release);

    expect($releaseService->currentRelease()->getFirstMediaUrl('image', 'card'))->not->toBe('');
});
