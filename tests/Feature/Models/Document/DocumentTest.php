<?php

use App\Models\Document\Document;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileUnacceptableForCollection;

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

it('stores any image as a png named after the original file', function (string $originalFileName) {
    $document = Document::factory()->create();
    $upload = UploadedFile::fake()->image($originalFileName);

    $image = $document->addImage($upload->getRealPath(), $originalFileName);

    expect($image)
        ->file_name->toBe('quad.png')
        ->name->toBe('quad')
        ->mime_type->toBe('image/png');
    expect(substr(Storage::disk(config('media-library.disk_name'))->get($image->getPathRelativeToRoot()), 0, 8))->toBe("\x89PNG\r\n\x1a\n");
})->with(['png' => 'quad.png', 'jpeg' => 'quad.jpg', 'gif' => 'quad.gif', 'webp' => 'quad.webp']);

it('rejects images that are not png when added directly', function () {
    $document = Document::factory()->create();

    $document->addMedia(UploadedFile::fake()->image('quad.jpg'))->toMediaCollection('images');
})->throws(FileUnacceptableForCollection::class);

it('stores content longer than a text column holds, in the document and its revision', function () {
    $content = str_repeat('a', 100_000);

    $document = Document::factory()->create(['content' => $content]);

    expect($document->fresh()->content)->toBe($content)
        ->and($document->revisions()->sole()->content)->toBe($content);
});
