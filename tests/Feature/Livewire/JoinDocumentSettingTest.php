<?php

use App\Enums\DocumentType;
use App\Enums\Permission;
use App\Livewire\Dashboard\Admin\Pages\LibrarySettingsPage;
use App\Models\Document\Document;
use App\Models\User;
use App\Settings\LibrarySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('shows no join page document by default', function () {
    Document::factory()->create();

    expect(app(LibrarySettings::class)->joinDocument())->toBeNull();
});

it('lets an admin choose and clear the join page document', function () {
    $admin = User::factory()->create();
    $admin->givePermissionTo(Permission::SiteSettingsEdit->value);
    $this->actingAs($admin);
    $document = Document::factory()->create();

    Livewire::test(LibrarySettingsPage::class)
        ->fillForm(['join_document_id' => $document->id])
        ->call('saveSettings')
        ->assertHasNoFormErrors();

    expect(app(LibrarySettings::class)->refresh()->joinDocument()?->id)->toBe($document->id);

    Livewire::test(LibrarySettingsPage::class)
        ->assertSchemaStateSet(['join_document_id' => $document->id])
        ->fillForm(['join_document_id' => null])
        ->call('saveSettings');

    expect(app(LibrarySettings::class)->refresh()->joinDocument())->toBeNull();
});

it('ignores a join page document that was deleted or is a link', function () {
    $settings = app(LibrarySettings::class);
    $link = Document::factory()->create(['type' => DocumentType::Link->value, 'content' => 'https://example.com']);
    $settings->join_document_id = $link->id;

    expect($settings->joinDocument())->toBeNull();

    $deleted = Document::factory()->create();
    $settings->join_document_id = $deleted->id;
    $deleted->delete();

    expect($settings->joinDocument())->toBeNull();
});
