<?php

use App\Models\Document\Document;
use App\Models\Document\DocumentMaintainer;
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

it('names the maintainer whose approval changes need', function () {
    $document = Document::factory()->create(['published' => true]);

    $this->get(route('documentation.show', [$document->category, $document]))
        ->assertOk()
        ->assertSee('Maintained By: ' . $document->maintainer->name)
        ->assertSee('approval of the maintainer');
});

it('shows an unmaintained document without the maintainer box', function () {
    $document = Document::factory()->create([
        'published' => true,
        'revision_history' => '* 2024-01-01 First release',
        'document_maintainer_id' => DocumentMaintainer::firstWhere('name', DocumentMaintainer::UNMAINTAINED)->id,
    ]);

    $this->get(route('documentation.show', [$document->category, $document]))
        ->assertOk()
        ->assertSee($document->content)
        ->assertDontSee('Maintained By:')
        ->assertDontSee('ratified')
        ->assertDontSee('2024-01-01 First release');
});

it('shows the table of contents only when the document has it turned on', function (bool $showToc) {
    $document = Document::factory()->create(['published' => true, 'show_toc' => $showToc, 'content' => "## Intro\n\nText"]);

    $response = $this->get(route('documentation.show', [$document->category, $document]));

    $response->assertOk()->assertSee('Intro');
    $showToc
        ? $response->assertSee('<ul class="my-0 text-sm space-y-3">', false)
        : $response->assertDontSee('<ul class="my-0 text-sm space-y-3">', false);
})->with(['on' => true, 'off' => false]);
