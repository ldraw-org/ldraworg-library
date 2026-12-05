<?php

use App\Enums\DocumentType;
use App\Enums\Permission;
use App\Livewire\Dashboard\Admin\Pages\DocumentEditPage;
use App\Models\Document\Document;
use App\Models\Document\DocumentCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        ->fillForm([
            'title' => 'New Spec',
            'type' => DocumentType::Markdown->value,
            'document_category_id' => $category->id,
            'maintainer' => 'Someone',
            'content' => 'Body text',
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertRedirectToRoute('admin.documents.edit', Document::firstWhere('title', 'New Spec'));

    expect(Document::firstWhere('title', 'New Spec'))
        ->slug->toBe('new-spec')
        ->order->toBe(5)
        ->document_category_id->toBe($category->id);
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
            'maintainer' => 'Someone',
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
            'maintainer' => 'Someone',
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
