<?php

use App\Livewire\JoinLdraw;
use App\Models\Document\Document;
use App\Models\Mybb\MybbUser;
use App\Models\User;
use App\Settings\LibrarySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * Signs in a user whose forum account is set in memory, so the page never queries the forum database.
 */
function actingAsForumUser(): User
{
    $user = User::factory()->create();
    $user->setRelation('forum_user', new MybbUser());
    test()->actingAs($user);

    return $user;
}

function setJoinDocument(?Document $document): void
{
    $settings = app(LibrarySettings::class);
    $settings->join_document_id = $document?->id;
    $settings->save();
}

it('shows the chosen document and names it in the acknowledgement', function () {
    actingAsForumUser();
    $document = Document::factory()->create(['title' => 'Membership Rules', 'content' => 'Rule body text']);
    setJoinDocument($document);

    Livewire::test(JoinLdraw::class)
        ->assertSee('Read Membership Rules')
        ->assertSee('Rule body text')
        ->assertSee('I affirm the goals of Membership Rules and will abide by its requirements')
        ->assertSchemaComponentVisible('bylaw-accept');
});

it('leaves out the document step and its acknowledgement when no document is chosen', function () {
    actingAsForumUser();
    setJoinDocument(null);

    Livewire::test(JoinLdraw::class)
        ->assertDontSee('I affirm the goals of')
        ->assertSchemaComponentHidden('bylaw-accept');
});

it('requires every acknowledgement to be ticked before joining', function () {
    actingAsForumUser();
    setJoinDocument(Document::factory()->create());

    Livewire::test(JoinLdraw::class)
        ->fillForm(['age-check' => true, 'person-check' => false])
        ->call('joinOrg')
        ->assertHasFormErrors(['person-check' => 'accepted', 'bylaw-accept' => 'accepted'])
        ->assertHasNoFormErrors(['age-check']);
});

it('does not let the browser change the identity check result', function () {
    actingAsForumUser();

    Livewire::test(JoinLdraw::class)->set('meetsId', false);
})->throws(CannotUpdateLockedPropertyException::class);
