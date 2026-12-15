<?php

use App\Enums\DocumentType;
use App\Enums\Permission;
use App\Livewire\Dashboard\Admin\Pages\DocumentEditPage;
use App\Models\Document\Document;
use App\Models\Document\DocumentCategory;
use App\Models\Document\DocumentMaintainer;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $manager = User::factory()->create();
    $manager->givePermissionTo(Permission::DocumentManage->value);
    $this->actingAs($manager);
});

it('creates a document and redirects to its edit page', function () {
    Document::factory()->create(['order' => 4]);
    $category = DocumentCategory::factory()->create();

    Livewire::test(DocumentEditPage::class)
        ->assertSchemaStateSet(['type' => DocumentType::Markdown->value, 'show_toc' => true])
        ->fillForm([
            'title' => 'New Spec',
            'document_category_id' => $category->id,
            'document_maintainer_id' => DocumentMaintainer::factory()->create()->id,
            'content' => 'Body text',
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertRedirectToRoute('admin.documents.edit', Document::firstWhere('title', 'New Spec'));

    expect(Document::firstWhere('title', 'New Spec'))
        ->slug->toBe('new-spec')
        ->order->toBe(5)
        ->document_category_id->toBe($category->id)
        ->show_toc->toBeTrue();
});

it('turns off the table of contents of a document', function () {
    $document = Document::factory()->create(['show_toc' => true]);

    Livewire::test(DocumentEditPage::class, ['document' => $document])
        ->fillForm(['show_toc' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($document->refresh()->show_toc)->toBeFalse();
});

it('updates an existing document without changing its slug', function () {
    $document = Document::factory()->create(['title' => 'Old Name', 'slug' => 'old-name']);

    Livewire::test(DocumentEditPage::class, ['document' => $document])
        ->assertSchemaStateSet(['title' => 'Old Name', 'slug' => 'old-name'])
        ->fillForm(['title' => 'Renamed Doc', 'content' => 'Changed'])
        ->assertSchemaStateSet(['slug' => 'old-name'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNoRedirect();

    expect($document->refresh())
        ->title->toBe('Renamed Doc')
        ->slug->toBe('old-name')
        ->content->toBe('Changed');
});

it('changes the slug only when it is edited directly', function () {
    $document = Document::factory()->create(['slug' => 'old-name']);

    Livewire::test(DocumentEditPage::class, ['document' => $document])
        ->fillForm(['slug' => 'new-name'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($document->refresh()->slug)->toBe('new-name');
});

it('rejects a slug already used in the same category', function () {
    $existing = Document::factory()->create(['title' => 'Taken', 'slug' => 'taken']);

    Livewire::test(DocumentEditPage::class)
        ->fillForm([
            'title' => 'Taken',
            'type' => DocumentType::Markdown->value,
            'document_category_id' => $existing->document_category_id,
            'document_maintainer_id' => DocumentMaintainer::factory()->create()->id,
            'content' => 'Body text',
        ])
        ->call('save')
        ->assertHasFormErrors(['slug' => 'unique']);

    expect(Document::where('slug', 'taken')->count())->toBe(1);
});

it('allows the same slug in a different category', function () {
    Document::factory()->create(['title' => 'Shared', 'slug' => 'shared']);

    Livewire::test(DocumentEditPage::class)
        ->fillForm([
            'title' => 'Shared',
            'type' => DocumentType::Markdown->value,
            'document_category_id' => DocumentCategory::factory()->create()->id,
            'document_maintainer_id' => DocumentMaintainer::factory()->create()->id,
            'content' => 'Body text',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Document::where('slug', 'shared')->count())->toBe(2);
});

it('previews the unsaved markdown content', function () {
    $document = Document::factory()->create(['content' => 'Original']);

    Livewire::test(DocumentEditPage::class, ['document' => $document])
        ->fillForm(['content' => "## Preview Heading\n\nSome **bold** text"])
        ->assertSeeHtml('<strong class="font-bold">bold</strong>')
        ->assertSee('Preview Heading');

    expect($document->refresh()->content)->toBe('Original');
});

it('requires a valid URL for link documents', function () {
    Livewire::test(DocumentEditPage::class)
        ->fillForm([
            'title' => 'External',
            'type' => DocumentType::Link->value,
            'document_category_id' => DocumentCategory::factory()->create()->id,
            'content' => 'not a url',
        ])
        ->call('save')
        ->assertHasFormErrors(['content']);

    expect(Document::where('title', 'External')->exists())->toBeFalse();
});

it('forbids users without document management permission', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(DocumentEditPage::class)->assertForbidden();
});

it('records a revision with the editor and change note when content changes', function () {
    $document = Document::factory()->create(['content' => 'Before']);

    Livewire::test(DocumentEditPage::class, ['document' => $document])
        ->fillForm(['content' => 'After', 'revision_note' => 'Clarified wording'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSchemaStateSet(['revision_note' => null]);

    expect($document->revisions()->count())->toBe(2)
        ->and($document->revisions()->first())
        ->content->toBe('After')
        ->note->toBe('Clarified wording')
        ->user_id->toBe(Auth::id());
});

it('warns and keeps the change note when no content changed', function () {
    $document = Document::factory()->create();

    Livewire::test(DocumentEditPage::class, ['document' => $document])
        ->fillForm(['published' => true, 'revision_note' => 'Published it'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Document saved without a history entry')
        ->assertSchemaStateSet(['revision_note' => 'Published it']);

    expect($document->refresh()->published)->toBeTrue()
        ->and($document->revisions()->count())->toBe(1);
});

it('records the first revision when a document is created', function () {
    Livewire::test(DocumentEditPage::class)
        ->fillForm([
            'title' => 'Fresh Doc',
            'type' => DocumentType::Markdown->value,
            'document_category_id' => DocumentCategory::factory()->create()->id,
            'document_maintainer_id' => DocumentMaintainer::factory()->create()->id,
            'content' => 'First draft',
            'revision_note' => 'Initial version',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Document::firstWhere('title', 'Fresh Doc')->revisions()->sole())
        ->content->toBe('First draft')
        ->note->toBe('Initial version');
});

it('does not record a revision when only flags or the slug change', function () {
    $document = Document::factory()->create();

    $document->update(['published' => true, 'restricted' => true, 'slug' => 'moved']);

    expect($document->revisions()->count())->toBe(1);
});

it('previews a past revision and restores it into the form without saving', function () {
    $document = Document::factory()->create(['content' => 'Old body']);
    $oldRevision = $document->revisions()->sole();
    $document->update(['content' => 'New body']);

    Livewire::test(DocumentEditPage::class, ['document' => $document])
        ->call('viewRevision', $oldRevision->id)
        ->assertSee('Old body')
        ->assertDontSee('New body')
        ->call('restoreRevision')
        ->assertSchemaStateSet([
            'content' => 'Old body',
            'revision_note' => 'Restored revision from ' . $oldRevision->created_at->format('Y-m-d H:i'),
        ])
        ->assertSet('viewingRevisionId', null);

    expect($document->refresh()->content)->toBe('New body')
        ->and($document->revisions()->count())->toBe(2);
});

it('cannot view a revision of another document', function () {
    $document = Document::factory()->create();
    $otherRevision = Document::factory()->create()->revisions()->sole();

    Livewire::test(DocumentEditPage::class, ['document' => $document])
        ->call('viewRevision', $otherRevision->id)
        ->assertNotFound();
});

it('converts html content to markdown in the form without saving it', function () {
    $document = Document::factory()->create(['content' => '<div class="old-cms"><h2>Colours</h2><p>Use <b>main</b> colours.</p></div>']);

    Livewire::test(DocumentEditPage::class, ['document' => $document])
        ->callAction(TestAction::make('convertHtml')->schemaComponent('content'))
        ->assertSchemaStateSet([
            'content' => "## Colours\n\nUse **main** colours.",
            'revision_note' => 'Converted from HTML',
        ]);

    expect($document->refresh()->content)->toBe('<div class="old-cms"><h2>Colours</h2><p>Use <b>main</b> colours.</p></div>');
});

it('keeps a change note already entered when converting html', function () {
    $document = Document::factory()->create(['content' => '<p>Text</p>']);

    Livewire::test(DocumentEditPage::class, ['document' => $document])
        ->fillForm(['revision_note' => 'Imported from the old site'])
        ->callAction(TestAction::make('convertHtml')->schemaComponent('content'))
        ->assertSchemaStateSet(['content' => 'Text', 'revision_note' => 'Imported from the old site']);
});

it('stores uploaded images as png and shows them in the preview', function () {
    Queue::fake();
    Storage::fake(config('media-library.disk_name'));
    $document = Document::factory()->create(['content' => '![Quad winding](quad.png)']);

    $component = Livewire::test(DocumentEditPage::class, ['document' => $document])
        ->assertSee('These images are not uploaded yet')
        ->fillForm(['images' => [UploadedFile::fake()->image('quad.jpg')]])
        ->call('save')
        ->assertHasNoFormErrors();

    $image = $document->refresh()->getFirstMedia('images');
    expect($image)
        ->file_name->toBe('quad.png')
        ->mime_type->toBe('image/png');
    $component->assertSeeHtml('src="' . strtok($image->getUrl(), '?'))
        ->assertDontSee('These images are not uploaded yet');
});

it('lists images the content uses that are not uploaded', function () {
    $document = Document::factory()->create(['content' => "![Quad winding](quad.png)\n\n![Bow tie](bowtie.png)"]);

    Livewire::test(DocumentEditPage::class, ['document' => $document])
        ->assertSee('These images are not uploaded yet')
        ->assertSee('quad.png')
        ->assertSee('bowtie.png');
});

it('offers the html conversion only for html content', function (string $content, bool $offered) {
    $document = Document::factory()->create(['content' => $content]);

    $component = Livewire::test(DocumentEditPage::class, ['document' => $document]);

    $offered
        ? $component->assertSee('Convert HTML to Markdown')
        : $component->assertDontSee('Convert HTML to Markdown');
})->with([
    'html' => ['<p>Use <b>main</b> colours.</p>', true],
    'markdown' => ["## Colours\n\nUse **main** colours.", false],
]);

it('adds a new maintainer to the list and selects it', function () {
    $document = Document::factory()->create();

    Livewire::test(DocumentEditPage::class, ['document' => $document])
        ->callAction(TestAction::make('createOption')->schemaComponent('document_maintainer_id'), data: ['name' => 'LDraw.org Standards Board'])
        ->assertHasNoActionErrors()
        ->call('save')
        ->assertHasNoFormErrors();

    expect($document->refresh()->maintainer->name)->toBe('LDraw.org Standards Board');
});

it('rejects adding a maintainer already in the list', function () {
    Livewire::test(DocumentEditPage::class)
        ->callAction(TestAction::make('createOption')->schemaComponent('document_maintainer_id'), data: ['name' => DocumentMaintainer::UNMAINTAINED])
        ->assertHasActionErrors(['name' => 'unique']);

    expect(DocumentMaintainer::where('name', DocumentMaintainer::UNMAINTAINED)->count())->toBe(1);
});

it('records a revision when the maintainer changes', function () {
    $document = Document::factory()->create();
    $unmaintained = DocumentMaintainer::firstWhere('name', DocumentMaintainer::UNMAINTAINED);

    Livewire::test(DocumentEditPage::class, ['document' => $document])
        ->fillForm(['document_maintainer_id' => $unmaintained->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($document->revisions()->first()->document_maintainer_id)->toBe($unmaintained->id);
});
