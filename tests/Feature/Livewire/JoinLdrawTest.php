<?php

use App\Jobs\SyncForumAccounts;
use App\Livewire\JoinLdraw;
use App\Models\Document\Document;
use App\Models\User;
use App\Settings\LibrarySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/**
 * Signs in a user whose account is linked to a forum account.
 */
function actingAsForumUser(): User
{
    $user = User::factory()->create(['forum_user_id' => 42, 'forum_username' => 'forum.user']);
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

it('sends a guest to the login page', function () {
    Livewire::test(JoinLdraw::class)->assertRedirect('/login');
});

it('does not offer membership to a user without a linked forum account', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(JoinLdraw::class)
        ->assertSee('You currently do not meet the identity verification requirements')
        ->call('joinOrg')
        ->assertForbidden();
});

it('makes a linked user a member and queues a forum sync', function () {
    Queue::fake([SyncForumAccounts::class]);
    Role::findOrCreate('LDraw Member');
    $user = actingAsForumUser();
    setJoinDocument(null);

    Livewire::test(JoinLdraw::class)
        ->fillForm(['age-check' => true, 'person-check' => true])
        ->call('joinOrg')
        ->assertHasNoFormErrors();

    expect($user->refresh()->hasRole('LDraw Member'))->toBeTrue();
    Queue::assertPushed(SyncForumAccounts::class);
});
