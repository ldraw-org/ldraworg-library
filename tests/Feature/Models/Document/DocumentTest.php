<?php

use App\Models\Document\Document;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Storage::fake(config('media-library.disk_name'));
});

it('keeps only the newest upload of each image file name', function () {
    $document = Document::factory()->create();
    $document->addMedia(UploadedFile::fake()->image('quad.png'))->toMediaCollection('images');
    $replacement = $document->addMedia(UploadedFile::fake()->image('quad.png'))->toMediaCollection('images');
    $other = $document->addMedia(UploadedFile::fake()->image('bowtie.png'))->toMediaCollection('images');

    $document->removeReplacedImages();

    expect($document->getMedia('images')->pluck('id')->sort()->values()->all())->toBe([$replacement->id, $other->id]);
});

it('maps image file names to their urls', function () {
    $document = Document::factory()->create();
    $image = $document->addMedia(UploadedFile::fake()->image('quad.png'))->toMediaCollection('images');

    $urls = $document->imageUrls();

    expect($urls)->toBe(['quad.png' => $image->getUrl()]);
});
