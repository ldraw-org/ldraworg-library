<?php

use App\Models\Document\Document;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('renders the revision history with the site markdown styles', function () {
    $document = Document::factory()->create([
        'published' => true,
        'revision_history' => "* 2024-01-01 First release\n* 2025-01-01 Second release",
    ]);

    $response = $this->get(route('documentation.show', [$document->category, $document]));

    $response->assertOk()
        ->assertSee('<ul class="pl-6 list-disc">', false)
        ->assertSee('2025-01-01 Second release');
});

it('shows the document images named in its content', function () {
    Queue::fake();
    Storage::fake(config('media-library.disk_name'));
    $document = Document::factory()->create(['published' => true, 'content' => '![Quad winding](quad.png)']);
    $image = $document->addMedia(UploadedFile::fake()->image('quad.png'))->toMediaCollection('images');

    $response = $this->get(route('documentation.show', [$document->category, $document]));

    $response->assertOk()
        ->assertSee('src="' . strtok($image->getUrl(), '?'), false);
});
