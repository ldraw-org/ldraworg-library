<?php

use App\Enums\DocumentType;
use App\Models\Document\Document;
use App\Models\Document\DocumentCategory;
use App\Models\Document\DocumentMaintainer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('lists only published, unrestricted documents, by category and document order', function () {
    $second = DocumentCategory::factory()->create(['title' => 'Second', 'slug' => 'second', 'order' => 2]);
    $first = DocumentCategory::factory()->create(['title' => 'First', 'slug' => 'first', 'order' => 1]);
    $hiddenOnly = DocumentCategory::factory()->create(['title' => 'Hidden', 'slug' => 'hidden', 'order' => 3]);
    Document::factory()->for($first, 'category')->create(['slug' => 'later', 'order' => 2, 'published' => true, 'draft' => true]);
    Document::factory()->for($first, 'category')->create(['slug' => 'earlier', 'order' => 1, 'published' => true]);
    Document::factory()->for($second, 'category')->create(['slug' => 'only', 'published' => true]);
    Document::factory()->for($first, 'category')->create(['slug' => 'unpublished', 'published' => false]);
    Document::factory()->for($hiddenOnly, 'category')->create(['slug' => 'restricted', 'published' => true, 'restricted' => true]);

    $response = $this->getJson(route('api.documents.index'));

    $response->assertOk()
        ->assertJsonPath('data.*.slug', ['first', 'second'])
        ->assertJsonPath('data.0.documents.*.slug', ['earlier', 'later'])
        ->assertJsonPath('data.0.documents.1.draft', true)
        ->assertJsonPath('data.0.documents.0.api_url', route('api.documents.show', ['first', 'earlier']))
        ->assertJsonPath('data.1.documents.*.slug', ['only']);
});

it('shares a document with absolute links and images in its rendered html', function () {
    Queue::fake();
    Storage::fake(config('media-library.disk_name'));
    $document = Document::factory()->create([
        'published' => true,
        'content' => "## Heading\n\nSee the [readme](/library/official/CAreadme.txt).\n\n![Quad](quad.png)",
        'revision_history' => '* 2024-01-01 First release',
    ]);
    $image = $document->addMedia(UploadedFile::fake()->image('quad.png'))->toMediaCollection('images');

    $response = $this->getJson(route('api.documents.show', [$document->category, $document]));

    $response->assertOk()
        ->assertJsonPath('data.slug', $document->slug)
        ->assertJsonPath('data.category.slug', $document->category->slug)
        ->assertJsonPath('data.maintainer', $document->maintainer->name)
        ->assertJsonPath('data.content', $document->content)
        ->assertJsonPath('data.images', ['quad.png' => url($image->getUrl())])
        ->assertJsonPath('data.revision_history', '* 2024-01-01 First release');
    expect($response->json('data.html'))
        ->toContain('href="' . url('/library/official/CAreadme.txt') . '"')
        ->toContain('src="' . url(strtok($image->getUrl(), '?')));
    expect($response->json('data.toc'))->toContain('Heading');
    expect($response->json('data.revision_history_html'))->toContain('2024-01-01 First release');
});

it('shares a link document as its target, without content', function () {
    $document = Document::factory()->create([
        'published' => true,
        'type' => DocumentType::Link,
        'content' => 'https://www.ldraw.org/somewhere',
        'document_maintainer_id' => DocumentMaintainer::firstWhere('name', DocumentMaintainer::UNMAINTAINED)->id,
    ]);

    $response = $this->getJson(route('api.documents.show', [$document->category, $document]));

    $response->assertOk()
        ->assertJsonPath('data.type', 'Link')
        ->assertJsonPath('data.link_url', 'https://www.ldraw.org/somewhere')
        ->assertJsonPath('data.maintainer', null)
        ->assertJsonPath('data.content', null)
        ->assertJsonPath('data.html', null);
});

it('does not reveal documents a visitor cannot read', function (array $state) {
    $document = Document::factory()->create($state);

    $response = $this->getJson(route('api.documents.show', [$document->category, $document]));

    $response->assertNotFound();
})->with([
    'unpublished' => [['published' => false]],
    'restricted' => [['published' => true, 'restricted' => true]],
]);

it('does not find a document under another category', function () {
    $document = Document::factory()->create(['published' => true]);
    $otherCategory = DocumentCategory::factory()->create();

    $response = $this->getJson(route('api.documents.show', [$otherCategory, $document]));

    $response->assertNotFound();
});
