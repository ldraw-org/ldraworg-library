<?php

use App\Jobs\MassHeaderGenerate;
use App\Jobs\RebuildUnofficialZip;
use App\Models\Part\Part;
use App\Services\Part\GenerateHeader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
});

it('rebuilds the unofficial zip once when the headers of unofficial parts change', function () {
    $parts = Part::factory()->unofficial()->count(2)->create();

    (new MassHeaderGenerate($parts->modelKeys()))->handle(app(GenerateHeader::class));

    Queue::assertPushed(RebuildUnofficialZip::class, 1);
});

it('marks an official part whose header changes as a minor edit and leaves the unofficial zip alone', function () {
    $part = Part::factory()->official()->create();

    (new MassHeaderGenerate([$part->id]))->handle(app(GenerateHeader::class));

    expect($part->fresh()->has_minor_edit)->toBeTrue();
    Queue::assertNotPushed(RebuildUnofficialZip::class);
});

it('marks no minor edit and leaves the zip alone when the headers stay the same', function () {
    $official = Part::factory()->official()->create();
    $unofficial = Part::factory()->unofficial()->create();
    foreach ([$official, $unofficial] as $part) {
        app(GenerateHeader::class)->updatePartHeader($part);
    }

    (new MassHeaderGenerate([$official->id, $unofficial->id]))->handle(app(GenerateHeader::class));

    expect($official->fresh()->has_minor_edit)->toBeFalse();
    Queue::assertNotPushed(RebuildUnofficialZip::class);
});
